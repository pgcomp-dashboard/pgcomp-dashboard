<?php

namespace App\Http\Controllers\User;

use App\Domain\Lattes\LattesZipXml;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Award\AwardCategorySuggestRequest;
use App\Http\Requests\Admin\Award\AwardRequest;
use App\Http\Resources\AwardCandidateResource;
use App\Http\Resources\AwardCategoryResource;
use App\Http\Resources\AwardPersonResource;
use App\Http\Resources\AwardResource;
use App\Enums\AwardStatus;
use App\Enums\UserType;
use App\Models\Award;
use App\Models\AwardInclusionNotice;
use App\Models\AwardCategory;
use App\Models\AwardGrantingType;
use App\Models\AwardGrantor;
use App\Models\AwardWinner;
use App\Services\AwardReviewService;
use App\Services\AwardService;
use App\Services\LattesAwardImporter;
use App\Services\SystemFunctionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Prêmios em que o usuário logado é envolvido (cadastrante ou premiado vinculado).
 */
class AwardController extends Controller
{
    private const SUBMISSION_DISABLED_MESSAGE = 'Não é possível enviar prêmios agora, a função foi desabilitada';

    public function __construct(private AwardService $service, private AwardReviewService $review)
    {
    }

    public function categories()
    {
        return response()->json([
            'data' => AwardCategory::orderBy('id')->get(['id', 'name']),
        ]);
    }

    /** Cria a categoria durante o cadastro do prêmio, ou devolve a existente com nome equivalente. */
    public function storeCategory(AwardCategorySuggestRequest $request)
    {
        [$category, $created] = $this->service->findOrCreateCategory($request->validated()['name']);

        return AwardCategoryResource::make($category)
            ->response()
            ->setStatusCode($created ? 201 : 200);
    }

    /** Formas de concessão: o usuário só escolhe; quem cria é a coordenação. */
    public function grantingTypes()
    {
        return response()->json(['data' => AwardGrantingType::listed()->get(['id', 'name'])]);
    }

    public function grantors()
    {
        return response()->json(['data' => AwardGrantor::listed()->get(['id', 'name'])]);
    }

    /** Cria o concedente durante o cadastro do prêmio, ou devolve o existente com nome equivalente. */
    public function storeGrantor(AwardCategorySuggestRequest $request)
    {
        $grantor = $this->service->findOrCreateGrantor($request->validated()['name']);

        return response()->json(
            ['data' => $grantor->only(['id', 'name'])],
            $grantor->wasRecentlyCreated ? 201 : 200,
        );
    }

    /** Docentes e discentes para escolher como premiados. */
    public function people(Request $request)
    {
        return AwardPersonResource::collection($this->service->people($request->user()));
    }

    /** "Meus prêmios": confirmados e a revisar, com o estado e o aviso de inclusão (CA-68, CA-72). */
    public function index(Request $request)
    {
        $status = $request->validate(['status' => ['nullable', Rule::enum(AwardStatus::class)]])['status'] ?? null;
        $userId = $request->user()->id;

        $awards = Award::with('category', 'user', 'winners')
            ->involving($userId)
            ->when($status, fn ($q) => $q->where('status', $status))
            ->withExists(['inclusionNotices as inclusion_notice' => fn ($q) => $q->where('user_id', $userId)])
            ->orderByDesc('year')
            ->orderByDesc('id')
            ->get();

        return AwardResource::collection($awards);
    }

    /**
     * Contador de pendências (CA-72): prêmios a revisar em que o usuário é envolvido, mais
     * prêmios confirmados em que a importação do Lattes o incluiu sem que ele tenha dado ciência.
     */
    public function pendingCount(Request $request)
    {
        $userId = $request->user()->id;

        $toReview = Award::toReview()->involving($userId)->count();
        $notices = AwardInclusionNotice::query()
            ->where('user_id', $userId)
            ->whereHas('award', fn ($q) => $q->confirmed()->whereHas('winners', fn ($w) => $w->where('user_id', $userId)))
            ->count();

        return response()->json(['data' => [
            'to_review' => $toReview,
            'inclusion_notices' => $notices,
            'total' => $toReview + $notices,
        ]]);
    }

    /** "Entendi": o usuário dá ciência de que a importação o incluiu no prêmio (CA-72). */
    public function acknowledgeInclusion(Request $request, Award $award)
    {
        if ($denied = $this->denyUnlessInvolved($request, $award, allowAdmin: false)) {
            return $denied;
        }

        AwardInclusionNotice::query()
            ->where('user_id', $request->user()->id)
            ->where('award_id', $award->id)
            ->delete();

        return response()->noContent();
    }

    /** Prêmios que podem ser do usuário: premiado não vinculado com o mesmo nome dele. */
    public function claimable(Request $request)
    {
        return AwardResource::collection($this->service->claimableBy($request->user()));
    }

    public function claim(Request $request, Award $award, AwardWinner $winner)
    {
        return new AwardResource($this->service->claim($award, $winner, $request->user()));
    }

    /**
     * Um só endpoint para o prêmio entrar: o formulário manual ou, com o campo "lattes",
     * o XML (ou ZIP) do currículo, de onde só os prêmios são importados.
     */
    public function store(Request $request, LattesAwardImporter $importer, SystemFunctionService $systemFunctions)
    {
        // A função "Envio de XML Lattes" desligada barra o discente nos dois envios, para o
        // formulário não virar um caminho alternativo enquanto o envio está fechado.
        if ($request->user()->type === UserType::STUDENT && ! $systemFunctions->isLattesXmlUploadEnabled()) {
            return $this->forbidden(self::SUBMISSION_DISABLED_MESSAGE);
        }

        if ($request->has('lattes')) {
            return $this->importFromLattes($request, $importer);
        }

        // Resolvido aqui, e não na assinatura, porque o FormRequest valida ao ser resolvido
        // e as regras do formulário não valem para o envio do Lattes.
        $form = app(AwardRequest::class);

        $award = $this->service->create(
            $form->safe()->except(['attachment', 'remove_attachment']),
            $form->user()->id,
            $form->file('attachment'),
            $form->boolean('confirm_similar'),
        );

        return (new AwardResource($award))->response()->setStatusCode(201);
    }

    /**
     * Atualiza via POST porque o PHP não lê multipart em PUT. Vale para qualquer envolvido.
     */
    public function update(AwardRequest $request, Award $award)
    {
        if ($denied = $this->denyUnlessInvolved($request, $award)) {
            return $denied;
        }

        $updated = $this->service->update(
            $award,
            $request->safe()->except(['attachment', 'remove_attachment']),
            $request->file('attachment'),
            $request->boolean('remove_attachment'),
            $request->boolean('confirm_similar'),
        );

        return new AwardResource($updated);
    }

    /** Só o cadastrante (ou um admin) exclui: os outros envolvidos usam "Sair do prêmio". */
    public function destroy(Request $request, Award $award)
    {
        if ($denied = $this->denyUnlessSubmitter($request, $award)) {
            return $denied;
        }

        $this->service->delete($award);

        return response()->noContent();
    }

    /** Premiado vinculado que não é o cadastrante desfaz o próprio vínculo. */
    public function leave(Request $request, Award $award)
    {
        $user = $request->user();

        if ($award->isSubmittedBy($user)) {
            throw ValidationException::withMessages([
                'award' => 'Quem cadastrou o prêmio não pode sair dele. Se ele não deveria existir, exclua-o.',
            ]);
        }

        if (! $award->hasLinkedWinner($user)) {
            return $this->forbidden('Você não é premiado neste prêmio.');
        }

        $this->service->leave($award, $user);

        return response()->noContent();
    }

    /** Descarta um prêmio a revisar: só o cadastrante ou um admin (CA-79 a CA-81). */
    public function discard(Request $request, Award $award)
    {
        if ($denied = $this->denyUnlessSubmitter(
            $request,
            $award,
            'Só quem cadastrou o prêmio pode descartá-lo. Para não aparecer mais nele, use "Sair do prêmio".',
        )) {
            return $denied;
        }

        $this->review->discard($award);

        return response()->noContent();
    }

    /** "É este prêmio?": candidatos do prêmio a revisar para o usuário logado (CA-83, CA-88). */
    public function candidates(Request $request, Award $award)
    {
        if ($denied = $this->denyUnlessInvolved($request, $award)) {
            return $denied;
        }

        return AwardCandidateResource::collection($this->review->candidatesFor($award, [$request->user()]));
    }

    /** "É este, me incluir": o usuário passa para o candidato e sai do prêmio a revisar (CA-84 a CA-88). */
    public function includeInCandidate(Request $request, Award $award, Award $candidate)
    {
        if ($denied = $this->denyUnlessInvolved($request, $award, allowAdmin: false)) {
            return $denied;
        }

        return new AwardResource($this->review->include($award, $candidate, $request->user()));
    }

    public function attachment(Request $request, Award $award)
    {
        if ($denied = $this->denyUnlessInvolved($request, $award)) {
            return $denied;
        }

        return $this->service->download($award);
    }

    /**
     * Diferente do envio em Produções, não substitui produções e projetos nem troca o
     * currículo guardado do usuário: o arquivo só é lido e apagado em seguida.
     */
    private function importFromLattes(Request $request, LattesAwardImporter $importer): JsonResponse
    {
        $user = $request->user();

        $request->validate([
            'lattes' => [
                'required',
                'file',
                'mimetypes:application/zip,application/x-zip-compressed,application/xml,text/xml',
                'max:5120',
            ],
        ]);

        $path = $request->file('lattes')->store('lattes-award-uploads');

        try {
            $curriculum = LattesZipXml::extractAwards($path);
        } catch (Throwable $e) {
            report($e);
            throw ValidationException::withMessages([
                'lattes' => 'Não foi possível ler o currículo. Envie o XML exportado do Lattes ou o ZIP dessa exportação.',
            ]);
        } finally {
            Storage::delete($path);
        }

        $summary = $importer->import($user, $curriculum['lattes_id'], $curriculum['awards']);

        return response()->json(['awards_summary' => $summary], 201);
    }

    /**
     * Responde 403 direto, no formato de erro da API, em vez de lançar exceção
     * (o Handler global converte qualquer exceção em 500).
     */
    private function denyUnlessInvolved(Request $request, Award $award, bool $allowAdmin = true): ?JsonResponse
    {
        $user = $request->user();
        if (($allowAdmin && $user->is_admin) || $award->isInvolving($user)) {
            return null;
        }

        return $this->forbidden('Você não participa deste prêmio.');
    }

    private function denyUnlessSubmitter(
        Request $request,
        Award $award,
        string $description = 'Só quem cadastrou o prêmio pode excluí-lo. Para não aparecer mais nele, use "Sair do prêmio".',
    ): ?JsonResponse {
        $user = $request->user();
        if ($user->is_admin || $award->isSubmittedBy($user)) {
            return null;
        }

        return $this->forbidden($description);
    }

    private function forbidden(string $description): JsonResponse
    {
        return response()->json(['errors' => [['description' => $description]]], 403);
    }
}
