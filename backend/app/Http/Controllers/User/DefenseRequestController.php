<?php

namespace App\Http\Controllers\User;

use App\Domain\DefenseRequests\DefenseRequestForms;
use App\Domain\DefenseRequests\DefenseRequestWorkflow;
use App\Enums\DefenseRequestStatus;
use App\Enums\UserType;
use App\Http\Controllers\Controller;
use App\Http\Requests\DefenseRequests\StoreDefenseRequest;
use App\Http\Resources\DefenseRequestResource;
use App\Models\DefenseRequest;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Solicitação de banca (qualificação/defesa de mestrado e doutorado) no portal.
 *
 * Personas:
 * - Discente: preenche para si mesmo e envia ao orientador (awaiting_advisor), sem as
 *   confirmações, que são declarações do orientador.
 * - Orientador (docente): revisa, marca as confirmações e envia (submitted). Também abre
 *   direto para um orientando.
 * - Coordenação (is_admin): as mesmas ações do orientador, para qualquer discente, pelas
 *   rotas /admin (store, update e notifyList daqui; o resto em Admin\DefenseRequestController).
 *
 * `intent` diz o que fazer: draft (grava incompleta), send (envia; é o padrão) ou save
 * (grava completa sem mudar de estado). Permissões: DefenseRequestPolicy. Estados e
 * transições: DefenseRequestStatus + DefenseRequestWorkflow.
 */
class DefenseRequestController extends Controller
{
    public function __construct(private DefenseRequestWorkflow $workflow) {}

    public function forms()
    {
        return response()->json([
            'data' => collect(DefenseRequestForms::all())
                ->map(fn ($form, $type) => ['type' => $type] + DefenseRequestForms::TYPE_MATRIX[$type] + $form)
                ->values(),
        ]);
    }

    /** As minhas (sou o discente; ou enviadas que abri ou sou o discente) e as dos meus orientandos atuais. ?archived=1 = arquivadas. */
    public function index(Request $request)
    {
        $me = $request->user();
        $advisees = $me->advisedes()->pluck('users.id');
        $requests = DefenseRequest::with(['user', 'advisor', 'archivedBy', 'updatedBy', 'sentBy', 'student.advisors'])
            ->when($request->boolean('archived'), fn ($q) => $q->onlyTrashed())
            // Quem abriu e deixou de orientar acompanha a enviada, mas não o rascunho de outra pessoa.
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('user_id', $me->id)
                ->where(fn ($q) => $q->where('status', DefenseRequestStatus::SUBMITTED)->orWhereNull('student_user_id')))
                ->orWhere('student_user_id', $me->id)
                ->orWhereIn('student_user_id', $advisees))
            ->orderByDesc('id')
            ->get();

        return DefenseRequestResource::collection($requests);
    }

    /** Para editar: as respostas completas, com CPF/Passaporte (DefenseRequestPolicy::viewDocuments). */
    public function show(DefenseRequest $defenseRequest)
    {
        return DefenseRequestResource::forEditing($this->loaded($defenseRequest));
    }

    public function store(StoreDefenseRequest $request)
    {
        $type = $request->validated()['type'];
        $student = $request->student();
        $defenseRequest = $this->workflow->open(
            $request->user(), $student, $type,
            fn (?User $advisor) => $this->answers($request, $type, $student, $advisor),
            (array) $request->input('data', []),
            draft: $request->intent() === StoreDefenseRequest::DRAFT,
        );

        return (new DefenseRequestResource($this->loaded($defenseRequest)))->response()->setStatusCode(201);
    }

    public function update(StoreDefenseRequest $request, DefenseRequest $defenseRequest)
    {
        $type = $request->validated()['type'];
        $answers = fn (?User $advisor, DefenseRequest $locked) => $this->answers($request, $type, $locked->student, $advisor, $locked);
        $arguments = [$defenseRequest, $request->user(), $type, $answers, (array) $request->input('data', [])];
        $version = (int) $request->input('version');
        $defenseRequest = $request->intent() === StoreDefenseRequest::SEND
            ? $this->workflow->submit(...$arguments, version: $version)
            : $this->workflow->save(...$arguments, draft: $request->intent() === StoreDefenseRequest::DRAFT, version: $version);

        return new DefenseRequestResource($this->loaded($defenseRequest));
    }

    /** Repete o e-mail à lista que falhou ou não tinha destino. */
    public function notifyList(Request $request, DefenseRequest $defenseRequest)
    {
        return new DefenseRequestResource($this->loaded($this->workflow->notifyList($defenseRequest, $request->user())));
    }

    /** DELETE: arquiva (soft delete). */
    public function destroy(Request $request, DefenseRequest $defenseRequest)
    {
        return new DefenseRequestResource($this->loaded($this->workflow->archive($defenseRequest, $request->user())));
    }

    public function restore(Request $request, DefenseRequest $defenseRequest)
    {
        return new DefenseRequestResource($this->loaded($this->workflow->restore($defenseRequest, $request->user())));
    }

    public function forceDestroy(Request $request, DefenseRequest $defenseRequest)
    {
        $this->workflow->destroy($defenseRequest, $request->user());

        return response()->noContent();
    }

    private function loaded(DefenseRequest $request): DefenseRequest
    {
        return $request->load(['user', 'advisor', 'archivedBy', 'updatedBy', 'sentBy', 'student.advisors']);
    }

    private function answers(StoreDefenseRequest $request, string $type, ?User $student, ?User $advisor, ?DefenseRequest $locked = null): array
    {
        $isStudent = $request->isStudent();
        $intent = $request->intent();
        $data = DefenseRequestForms::only($type, $request->input('data', []), withConfirmations: ! $isStudent, draft: $intent === StoreDefenseRequest::DRAFT);
        if ($isStudent && $locked && $intent !== StoreDefenseRequest::SEND) {
            // O discente não marca nem apaga as confirmações; ao entregar ao orientador elas começam desmarcadas.
            $data = array_filter($locked->data, fn ($key) => str_starts_with($key, 'confirm_'), ARRAY_FILTER_USE_KEY) + $data;
        }
        if ($student) {
            $data['student_name'] = $student->name;
        }
        $data['advisor'] = $advisor?->name ?? ($locked->data['advisor'] ?? '');

        $memberIds = collect($data)->map(fn ($v) => is_array($v) ? ($v['user_id'] ?? null) : null)->filter()->all();
        $professors = User::where('type', UserType::PROFESSOR)->whereIn('id', $memberIds)->get()->keyBy('id');
        foreach ($data as $key => $value) {
            if (is_array($value) && ($professor = $professors->get($value['user_id'] ?? 0))) {
                $data[$key]['name'] = $professor->name;
            }
        }

        return $data;
    }
}
