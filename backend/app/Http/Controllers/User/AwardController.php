<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Award\AwardCategorySuggestRequest;
use App\Http\Requests\Admin\Award\AwardRequest;
use App\Http\Requests\Admin\Award\ImportAwardsRequest;
use App\Http\Resources\AwardCategoryResource;
use App\Http\Resources\AwardPersonResource;
use App\Http\Resources\AwardResource;
use App\Models\Award;
use App\Models\AwardCategory;
use App\Models\AwardWinner;
use App\Services\AwardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Prêmios em que o usuário logado é envolvido (cadastrante ou premiado vinculado).
 */
class AwardController extends Controller
{
    public function __construct(private AwardService $service)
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

    /** Docentes e discentes para escolher como premiados. */
    public function people(Request $request)
    {
        return AwardPersonResource::collection($this->service->people($request->user()));
    }

    public function index(Request $request)
    {
        $awards = Award::with('category', 'user', 'winners')
            ->involving($request->user()->id)
            ->orderByDesc('year')
            ->orderByDesc('id')
            ->get();

        return AwardResource::collection($awards);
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

    public function store(AwardRequest $request)
    {
        $award = $this->service->create(
            $request->safe()->except(['attachment', 'remove_attachment']),
            $request->user()->id,
            $request->file('attachment'),
            $request->boolean('confirm_similar'),
        );

        return (new AwardResource($award))->response()->setStatusCode(201);
    }

    public function import(ImportAwardsRequest $request)
    {
        return response()->json(
            $this->service->import(
                $request->validated()['awards'],
                $request->user()->id,
            ),
            201,
        );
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

    public function attachment(Request $request, Award $award)
    {
        if ($denied = $this->denyUnlessInvolved($request, $award)) {
            return $denied;
        }

        return $this->service->download($award);
    }

    /**
     * Responde 403 direto, no formato de erro da API, em vez de lançar exceção
     * (o Handler global converte qualquer exceção em 500).
     */
    private function denyUnlessInvolved(Request $request, Award $award): ?JsonResponse
    {
        $user = $request->user();
        if ($user->is_admin || $award->isInvolving($user)) {
            return null;
        }

        return $this->forbidden('Você não participa deste prêmio.');
    }

    private function denyUnlessSubmitter(Request $request, Award $award): ?JsonResponse
    {
        $user = $request->user();
        if ($user->is_admin || $award->isSubmittedBy($user)) {
            return null;
        }

        return $this->forbidden('Só quem cadastrou o prêmio pode excluí-lo. Para não aparecer mais nele, use "Sair do prêmio".');
    }

    private function forbidden(string $description): JsonResponse
    {
        return response()->json(['errors' => [['description' => $description]]], 403);
    }
}
