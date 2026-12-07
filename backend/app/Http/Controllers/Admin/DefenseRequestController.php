<?php

namespace App\Http\Controllers\Admin;

use App\Domain\DefenseRequests\DefenseRequestWorkflow;
use App\Http\Controllers\Controller;
use App\Http\Resources\DefenseRequestResource;
use App\Models\DefenseRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * A coordenação acompanha todas as solicitações de banca e pode arquivar, restaurar
 * e apagar de vez (DefenseRequestPolicy). Cadastrar, alterar e enviar usam o mesmo controller
 * do portal (User\DefenseRequestController). ?archived=1 lista as arquivadas.
 */
class DefenseRequestController extends Controller
{
    public function __construct(private DefenseRequestWorkflow $workflow) {}

    public function index(Request $request)
    {
        return DefenseRequestResource::collection(
            DefenseRequest::with(['user', 'advisor', 'archivedBy', 'updatedBy', 'sentBy', 'student.advisors'])
                ->when($request->boolean('archived'), fn ($q) => $q->onlyTrashed())
                ->orderByDesc('id')
                ->get()
        );
    }

    public function history(Request $request)
    {
        $input = $request->validate(['q' => 'nullable|string|max:200', 'bucket' => 'required|in:active,archived']);
        $term = trim($input['q'] ?? '');

        return DB::table('classified_historical_requests')->where('bucket', $input['bucket'])
            ->select('kind', 'submitted_at', 'student_name', 'student_id', 'title', 'advisor',
                'scheduled_date', 'suggested_date', 'defense_date', 'date_state',
                'composition_unconfirmed', 'source_versions', 'reason')
            ->when($term !== '', fn ($query) => $query->where(function ($search) use ($term) {
                $search->where('student_name', 'like', "%{$term}%")->orWhere('title', 'like', "%{$term}%");
            }))
            ->orderByDesc('submitted_at')->orderBy('kind')->paginate(25);
    }

    public function moveHistorical(Request $request)
    {
        $input = $request->validate([
            'kind' => 'required|string', 'submitted_at' => 'required|string|max:30',
            'bucket' => 'required|in:active,archived',
        ]);
        $key = ['kind' => $input['kind'], 'submitted_at' => $input['submitted_at']];
        $studentId = DB::table('classified_historical_requests')->where($key)->value('student_id');
        DB::transaction(function () use ($input, $key, $studentId) {
            if ($studentId) {
                DB::table('users')->where('id', $studentId)->lockForUpdate()->first();
            }
            $placement = DB::table('historical_board_placement')->where($key)->lockForUpdate()->first();
            abort_unless($placement, 404);
            $row = DB::table('classified_historical_requests')->where($key)->first();
            abort_unless($row, 404);
            if ($row->student_id != $studentId) {
                throw new \App\Domain\DefenseRequests\DefenseRequestConflict('O vínculo mudou. Recarregue a ficha.');
            }
            if ($placement->bucket === $input['bucket']) {
                return;
            }
            if ($input['bucket'] === 'active') {
                if ($placement->reason === 'portal_source' && DB::table('board_portal_sources')->where($key)->whereNotNull('request_id')->exists()) {
                    throw new \App\Domain\DefenseRequests\DefenseRequestConflict('Essa resposta já integra uma solicitação do portal.');
                }
                if (! $row->student_id || ! $row->scheduled_date || $row->defense_date ||
                    $row->scheduled_date < now('America/Bahia')->toDateString()) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['date' => 'Confira o vínculo e a data prevista antes de restaurar.']);
                }
                $conflict = DefenseRequest::where('student_user_id', $row->student_id)->where('type', $row->kind)->exists()
                    || DB::table('classified_historical_requests')->where('student_id', $row->student_id)
                        ->where('kind', $row->kind)->where('bucket', 'active')->exists();
                if ($conflict) {
                    throw new \App\Domain\DefenseRequests\DefenseRequestConflict('Já existe uma solicitação em andamento para este discente e tipo.');
                }
            }
            DB::table('historical_board_placement')->where($key)->update(['bucket' => $input['bucket'], 'reason' => 'manual']);
        });

        return response()->noContent();
    }

    /** Detalhes para a coordenação, com CPF/Passaporte (a listagem não traz). */
    public function show(DefenseRequest $defenseRequest)
    {
        return DefenseRequestResource::forEditing($this->loaded($defenseRequest));
    }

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
}
