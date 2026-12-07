<?php

namespace App\Http\Resources;

use App\Domain\DefenseRequests\CommitteeMember;
use App\Domain\DefenseRequests\DefenseRequestDenied;
use App\Domain\DefenseRequests\DefenseRequestForms;
use App\Domain\DefenseRequests\DefenseRequestListMailer;
use App\Enums\DefenseRequestStatus;
use App\Models\DefenseRequest;
use App\Policies\DefenseRequestPolicy;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

class DefenseRequestResource extends JsonResource
{
    private bool $editing = false;

    /** Com CPF/Passaporte e os orientadores do cadastro; 403 para quem não edita. */
    public static function forEditing(DefenseRequest $request): self
    {
        $response = Gate::inspect('viewDocuments', $request);
        if ($response->denied()) {
            throw new DefenseRequestDenied($response->message());
        }
        $resource = new self($request);
        $resource->editing = true;

        return $resource;
    }

    public function toArray($request): array
    {
        $person = fn ($user) => $user ? ['id' => $user->id, 'name' => $user->name] : null;
        $viewer = $request->user();
        // can_* = mesmas regras das rotas (DefenseRequestPolicy).
        $can = fn (string $ability) => $viewer !== null && Gate::forUser($viewer)->allows($ability, $this->resource);

        $source = $this->editing && \Illuminate\Support\Facades\Schema::hasTable('board_portal_sources')
            ? \Illuminate\Support\Facades\DB::table('board_portal_sources')->where('request_id', $this->id)->first()
            : null;
        return [
            'date_evidence' => $source ? ['form' => $source->form_date, 'portal' => $source->portal_date,
                'kind' => $source->kind, 'stamp' => $source->submitted_at] : null,
            'id' => $this->id,
            'type' => $this->type,
            'type_label' => DefenseRequestForms::get($this->type)['label'] ?? $this->type,
            'status' => $this->status,
            // Não pode se chamar "data": o Laravel deixaria de envolver a resposta em "data".
            // CPF/Passaporte só sai em forEditing.
            'answers' => array_map(fn ($value) => CommitteeMember::toShow($value, $this->editing), $this->data ?? []),
            ...($this->editing ? [
                'advisors' => $this->student?->advisors->sortBy('id')->map(fn ($u) => CommitteeMember::fromUser($u))->values() ?? [],
                'co_advisors' => $this->student?->coadvisors->sortBy('id')->map(fn ($u) => CommitteeMember::fromUser($u))->values() ?? [],
            ] : []),
            'schema_version' => $this->schema_version,
            'student_user_id' => $this->student_user_id,
            'advisor_user_id' => $this->advisor_user_id,
            'submitted_by' => $this->whenLoaded('user', fn () => $this->user ? [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
            ] : null),
            // Rascunho e aguardando: quem revisa é o orientador atual do cadastro. Enviada: quem enviou.
            'advisor' => $this->whenLoaded('advisor', fn () => $this->status !== DefenseRequestStatus::SUBMITTED && $this->student
                ? $person($this->student->advisors->sortBy('id')->first())
                : $person($this->advisor)),
            'archived_at' => $this->deleted_at,
            'archived_by' => $this->whenLoaded('archivedBy', fn () => $person($this->archivedBy)),
            'version' => $this->version,
            'updated_by' => $this->whenLoaded('updatedBy', fn () => $person($this->updatedBy)),
            'updated_at' => $this->updated_at,
            'sent_by' => $this->whenLoaded('sentBy', fn () => $person($this->sentBy)),
            // Alterações depois do envio (quem, quando e quais campos).
            'edits' => $this->edits ?? [],
            // Enviada em versão antiga: a frase que o orientador marcou na época.
            'confirmations_version' => $this->confirmations_version ?? $this->schema_version,
            'confirmation_labels' => (object) ($this->status->isSubmitted() ? DefenseRequestForms::confirmationLabels($this->confirmations_version ?? $this->schema_version) : []),
            'list_notification' => $this->list_notification,
            'list_notified_at' => $this->list_notified_at,
            'my_role' => $viewer ? DefenseRequestPolicy::role($viewer, $this->resource) : null,
            'can_update' => $can('update'),
            'can_send' => $can('send'),
            'can_notify_list' => $can('notifyList') && DefenseRequestListMailer::refusal($this->resource) === null,
            'can_review' => $can('review'),
            'can_archive' => $can('archive'),
            'can_restore' => $can('restore'),
            'can_delete' => $can('forceDelete'),
            'submitted_at' => $this->submitted_at,
            'created_at' => $this->created_at,
        ];
    }
}
