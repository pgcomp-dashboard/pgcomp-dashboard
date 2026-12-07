<?php

namespace App\Domain\DefenseRequests;

use App\Enums\DefenseRequestStatus;
use App\Models\DefenseRequest;
use App\Models\User;
use App\Policies\DefenseRequestPolicy;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Transições da solicitação de banca. Cada uma roda numa transação que trava primeiro a
 * linha do discente (a mesma que a secretaria trava ao mudar vínculos, ver AdvisorLinkGuard)
 * e depois a da solicitação. Dentro do lock a policy e as regras são conferidas de novo:
 * o que o FormRequest viu antes pode ter mudado. Verificado em _local/formal (TLA+, Fixed).
 */
class DefenseRequestWorkflow
{
    public function __construct(private DefenseRequestNotifier $notifier, private DefenseRequestListMailer $listMailer) {}

    /**
     * Nova: rascunho; ou discente → aguarda o orientador; ou orientador/coordenação → já enviada.
     *
     * @param  Closure(?User $advisor, ?DefenseRequest $locked): array  $answers  monta as respostas com o orientador resolvido aqui dentro
     */
    public function open(User $actor, User $student, string $type, Closure $answers, array $rawData, bool $draft = false): DefenseRequest
    {
        return $this->run(function (Closure $notify) use ($actor, $student, $type, $answers, $rawData, $draft) {
            $student = $this->lockStudent($student->id);
            DefenseRequestRules::assert($draft
                ? DefenseRequestRules::forDraft($actor, $student, $type)
                : DefenseRequestRules::forOpen($actor, $student, $type, $rawData));
            $this->assertNoOtherInProgress($student, $type);

            $status = match (true) {
                $draft => DefenseRequestStatus::DRAFT,
                $actor->id === $student->id => DefenseRequestStatus::AWAITING_ADVISOR,
                default => DefenseRequestStatus::SUBMITTED,
            };
            // O orientador atual do cadastro, lido dentro do lock (nulo só em rascunho: a regra acima garante).
            $advisor = $this->advisorFor($actor, $student);

            $request = DefenseRequest::create([
                'user_id' => $actor->id,
                'student_user_id' => $student->id,
                'advisor_user_id' => $advisor?->id,
                'type' => $type,
                'data' => $answers($advisor),
                'schema_version' => DefenseRequestForms::VERSION,
                'confirmations_version' => DefenseRequestForms::VERSION,
                'updated_by_user_id' => $actor->id,
                'status' => $status,
                ...$this->submission($status, $actor),
            ]);
            // Quem abre e já envia: o aviso é o de "enviada", não o de "para revisar".
            $notify($status->isSubmitted() ? DefenseRequestNotifier::SUBMITTED : DefenseRequestNotifier::OPENED, $request, $actor);

            return $request;
        });
    }

    /**
     * Enviar uma já gravada: o discente entrega o rascunho ao orientador; o orientador atual ou
     * a coordenação envia à coordenação e à lista.
     */
    public function submit(DefenseRequest $request, User $actor, string $type, Closure $answers, array $rawData, ?int $version = null): DefenseRequest
    {
        return $this->run(function (Closure $notify) use ($request, $actor, $type, $answers, $rawData, $version) {
            [$student, $locked] = $this->lock($request);
            DefenseRequestConflict::assertVersion($locked, $version);
            if (! $locked->status->canTransitionTo(DefenseRequestStatus::SUBMITTED)) {
                throw new DefenseRequestConflict('Esta solicitação já foi enviada à coordenação.');
            }
            $this->authorize($actor, 'send', $locked);
            $handsOver = DefenseRequestPolicy::role($actor, $locked) === DefenseRequestPolicy::STUDENT;
            if ($student) {
                DefenseRequestRules::assert(DefenseRequestRules::hasAdvisor($actor, $student));
                DefenseRequestRules::assert(DefenseRequestRules::forReview($student, $type, $rawData));
                $this->assertNoOtherInProgress($student, $type, except: $locked->id);
            }
            $advisor = $student ? $this->advisorFor($actor, $student, $locked) : $actor;
            $status = $handsOver ? DefenseRequestStatus::AWAITING_ADVISOR : DefenseRequestStatus::SUBMITTED;

            $locked->update([
                ...$this->content($locked, $actor, $type, $answers($advisor, $locked), $advisor),
                'confirmations_version' => DefenseRequestForms::VERSION,
                'status' => $status,
                ...$this->submission($status, $actor),
            ]);
            $notify($handsOver ? DefenseRequestNotifier::OPENED : DefenseRequestNotifier::SUBMITTED, $locked, $actor);

            return $locked;
        });
    }

    /**
     * Gravar sem mudar de estado nem avisar ninguém: incompleta ($draft) ou completa. Depois de
     * enviada, quem alterou, quando e o quê fica em `edits`; as confirmações do orientador só
     * mudam pelo orientador ou pela coordenação.
     */
    public function save(DefenseRequest $request, User $actor, string $type, Closure $answers, array $rawData, bool $draft, ?int $version = null): DefenseRequest
    {
        return $this->run(function () use ($request, $actor, $type, $answers, $rawData, $draft, $version) {
            [$student, $locked] = $this->lock($request);
            DefenseRequestConflict::assertVersion($locked, $version);
            $this->authorize($actor, $draft ? 'saveDraft' : 'saveChanges', $locked);
            $role = DefenseRequestPolicy::role($actor, $locked);
            $submitted = $locked->status->isSubmitted();
            if ($submitted && $role === DefenseRequestPolicy::STUDENT && $type !== $locked->type) {
                throw ValidationException::withMessages(['type' => 'Depois de enviada, só o orientador ou a coordenação troca o tipo de banca (o novo tipo pede outras confirmações).']);
            }
            if ($student) {
                DefenseRequestRules::assert($draft
                    ? DefenseRequestRules::level($student, $type)
                    : DefenseRequestRules::forReview($student, $type, $rawData, $submitted ? ($locked->data['date'] ?? null) : null));
                $this->assertNoOtherInProgress($student, $type, except: $locked->id);
            }
            // Enviada: continua o orientador que confirmou, a não ser que o orientador atual a altere.
            $advisor = match (true) {
                ! $student => $locked->advisor,
                $submitted && $role !== DefenseRequestPolicy::ADVISOR => $locked->advisor,
                default => $this->advisorFor($actor, $student, $locked),
            };
            $content = $this->content($locked, $actor, $type, $answers($advisor, $locked), $advisor);
            $content['confirmations_version'] = $role === DefenseRequestPolicy::STUDENT
                ? ($locked->confirmations_version ?? $locked->schema_version)
                : DefenseRequestForms::VERSION;
            if ($submitted && ($fields = DefenseRequestChanges::between($locked, $type, $content['data'])) !== []) {
                $content['edits'] = [...($locked->edits ?? []), [
                    'user_id' => $actor->id,
                    'name' => $actor->name,
                    'role' => $role,
                    'at' => now()->toIso8601String(),
                    'fields' => $fields,
                ]];
            }
            $locked->update($content);

            return $locked;
        });
    }

    /** Repetir o e-mail à lista que falhou (ou que não tinha destino). Nunca duas vezes. */
    public function notifyList(DefenseRequest $request, User $actor): DefenseRequest
    {
        return $this->run(function () use ($request, $actor) {
            [, $locked] = $this->lock($request);
            $this->authorize($actor, 'notifyList', $locked);
            if ($refusal = DefenseRequestListMailer::refusal($locked)) {
                throw new DefenseRequestConflict($refusal);
            }
            $locked->update(DefenseRequestListMailer::claim());

            return $locked;
        });
    }

    /** Arquivar (soft delete): sai da lista e da regra de duplicata; pode ser restaurada. */
    public function archive(DefenseRequest $request, User $actor): DefenseRequest
    {
        return $this->run(function (Closure $notify) use ($request, $actor) {
            [, $locked] = $this->lock($request);
            $this->authorize($actor, 'archive', $locked);
            $locked->update(['archived_by_user_id' => $actor->id]);
            $locked->delete();
            $notify(DefenseRequestNotifier::ARCHIVED, $locked, $actor);

            return $locked;
        });
    }

    /**
     * Restaurar: volta como estava, se não houver outra do mesmo tipo em andamento e, se
     * ainda aguarda o orientador, se o discente tiver orientador (a trava do último
     * orientador não olha arquivadas; o TLA+ achou o caminho arquivar → desvincular → restaurar).
     */
    public function restore(DefenseRequest $request, User $actor): DefenseRequest
    {
        return $this->run(function (Closure $notify) use ($request, $actor) {
            [$student, $locked] = $this->lock($request);
            $this->authorize($actor, 'restore', $locked);
            if ($student) {
                $this->assertNoOtherInProgress($student, $locked->type, except: $locked->id, restoring: true);
                if ($locked->status === DefenseRequestStatus::AWAITING_ADVISOR && ! $student->advisors()->exists()) {
                    throw ValidationException::withMessages(['advisor_id' => "{$student->name} está sem orientador vinculado. Peça à secretaria para vincular antes de restaurar esta solicitação."]);
                }
            }
            $locked->archived_by_user_id = null;
            $locked->restore();
            $notify(DefenseRequestNotifier::RESTORED, $locked, $actor);

            return $locked;
        });
    }

    /** Apagar de vez (sem volta). */
    public function destroy(DefenseRequest $request, User $actor): void
    {
        $this->run(function (Closure $notify) use ($request, $actor) {
            [, $locked] = $this->lock($request);
            $this->authorize($actor, 'forceDelete', $locked);
            $notify(DefenseRequestNotifier::DELETED, $locked, $actor);
            $locked->forceDelete();
        });
    }

    // ---- apoio ------------------------------------------------------------------

    /**
     * Roda a transição numa transação; o aviso preparado lá dentro (via $notify) só é
     * enviado se ela terminar sem erro. O mesmo vale para o e-mail à lista, quando a
     * transição o reservou (list_notification = sending).
     */
    private function run(Closure $transition): mixed
    {
        $pending = null;
        // Closure normal (não arrow fn): $pending precisa ser a mesma variável lá dentro.
        $result = DB::transaction(function () use ($transition, &$pending) {
            return $transition(function (string $event, DefenseRequest $request, User $actor) use (&$pending) {
                $pending = $this->notifier->prepare($event, $request, $actor);
            });
        });
        $pending?->__invoke();
        if ($result instanceof DefenseRequest && $result->list_notification === DefenseRequestListMailer::SENDING
            && ($result->wasRecentlyCreated || $result->wasChanged(['list_notification', 'list_attempted_at']))) {
            $this->listMailer->deliver($result);
        }

        return $result;
    }

    /** O que muda ao passar a "enviada": data, quem enviou e a reserva do e-mail à lista. */
    private function submission(DefenseRequestStatus $status, User $actor): array
    {
        return $status->isSubmitted()
            ? ['submitted_at' => now(), 'sent_by_user_id' => $actor->id] + DefenseRequestListMailer::claim()
            : [];
    }

    private function content(DefenseRequest $locked, User $actor, string $type, array $data, ?User $advisor): array
    {
        return [
            'type' => $type,
            'data' => $data,
            'schema_version' => DefenseRequestForms::VERSION,
            'advisor_user_id' => $advisor?->id,
            'updated_by_user_id' => $actor->id,
            'version' => $locked->version + 1,
        ];
    }

    /** Quem age, se orienta o discente; senão o já gravado, se ainda orienta; senão o primeiro do cadastro. */
    private function advisorFor(User $actor, User $student, ?DefenseRequest $request = null): ?User
    {
        $advisors = $student->advisors()->orderBy('users.id')->get();

        return $advisors->firstWhere('id', $actor->id)
            ?? $advisors->firstWhere('id', $request?->advisor_user_id)
            ?? $advisors->first();
    }

    private function lockStudent(int $id): User
    {
        return User::whereKey($id)->lockForUpdate()->firstOrFail();
    }

    /** Discente primeiro, solicitação depois (mesma ordem em todas as transições: sem deadlock). */
    private function lock(DefenseRequest $request): array
    {
        $student = $request->student_user_id ? $this->lockStudent($request->student_user_id) : null;
        $locked = DefenseRequest::withTrashed()->whereKey($request->id)->lockForUpdate()->first();
        if (! $locked) {
            throw new DefenseRequestConflict('Esta solicitação foi apagada.');
        }

        return [$student, $locked];
    }

    private function authorize(User $user, string $ability, DefenseRequest $request): void
    {
        $response = Gate::forUser($user)->inspect($ability, $request);
        if ($response->denied()) {
            throw new DefenseRequestDenied($response->message() ?: 'Você não pode fazer isso nesta solicitação.');
        }
    }

    private function assertNoOtherInProgress(User $student, string $type, ?int $except = null, bool $restoring = false): void
    {
        if (Schema::hasTable('historical_board_placement') &&
            DB::table('classified_historical_requests')->where('bucket', 'active')
                ->where('student_id', $student->id)->where('kind', $type)->exists()) {
            throw ValidationException::withMessages(['type' => 'Já existe uma banca em andamento para este discente e tipo. Consulte a aba Ativas.']);
        }

        // Arquivadas ficam de fora (SoftDeletes).
        $other = DefenseRequest::query()
            ->where('student_user_id', $student->id)
            ->where('type', $type)
            ->whereIn('status', DefenseRequestStatus::inProgress())
            ->when($except, fn ($q) => $q->whereKeyNot($except))
            ->first();

        if ($other) {
            $label = DefenseRequestForms::get($type)['label'];
            $message = match (true) {
                $restoring => "Já existe outra solicitação de {$label} em andamento para este discente. Arquive aquela antes de restaurar esta.",
                $other->status === DefenseRequestStatus::DRAFT => "Já existe um rascunho de {$label} para este discente. Continue por ele, em Acompanhar.",
                default => "Já existe uma solicitação de {$label} em andamento para este discente. Se o Colegiado a indeferiu, arquive-a e envie uma nova, ajustada.",
            };

            throw ValidationException::withMessages(['type' => $message]);
        }
    }
}
