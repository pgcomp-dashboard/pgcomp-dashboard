<?php

namespace App\Policies;

use App\Enums\DefenseRequestStatus;
use App\Enums\UserType;
use App\Models\DefenseRequest;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Única fonte de "quem pode o quê" na solicitação de banca. O request, o Resource
 * (can_*) e o DefenseRequestWorkflow (de novo, dentro do lock) usam esta policy.
 *
 * Papéis em cada solicitação (role): o discente da defesa, o orientador atual do cadastro e
 * a coordenação (is_admin). Os três cadastram, alteram e arquivam; o envio final é do
 * orientador ou da coordenação. Quem abriu e não é mais um deles não edita.
 */
class DefenseRequestPolicy
{
    public const STUDENT = 'student';

    public const ADVISOR = 'advisor';

    public const ADMIN = 'admin';

    private const ONLY_EDITORS = 'Só o discente, o orientador atual ou a coordenação podem';

    public function create(User $user): Response
    {
        return $user->is_admin || in_array($user->type, [UserType::STUDENT, UserType::PROFESSOR], true)
            ? Response::allow()
            : Response::deny('Quem abre a solicitação é o discente, o orientador ou a coordenação.');
    }

    /** Alterar, em qualquer estado (arquivada, só depois de restaurar). */
    public function update(User $user, DefenseRequest $request): Response
    {
        if ($request->trashed()) {
            return Response::deny('Esta solicitação foi arquivada.');
        }

        return self::role($user, $request) !== null ? Response::allow() : Response::deny(self::ONLY_EDITORS.' alterar esta solicitação.');
    }

    /** Gravar incompleta: rascunho; e, enquanto aguarda, só quem vai enviar (o discente já entregou). */
    public function saveDraft(User $user, DefenseRequest $request): Response
    {
        $update = $this->update($user, $request);
        if ($update->denied()) {
            return $update;
        }

        return match (true) {
            $request->status === DefenseRequestStatus::DRAFT,
            $request->status === DefenseRequestStatus::AWAITING_ADVISOR && self::role($user, $request) !== self::STUDENT => Response::allow(),
            $request->status === DefenseRequestStatus::AWAITING_ADVISOR => Response::deny('Esta solicitação já está com o orientador. Complete os campos e salve as alterações.'),
            default => Response::deny('Esta solicitação já foi enviada à coordenação.'),
        };
    }

    /** Gravar completa, sem mudar de estado nem reenviar e-mail. */
    public function saveChanges(User $user, DefenseRequest $request): Response
    {
        $update = $this->update($user, $request);

        return $update->allowed() && $request->status === DefenseRequestStatus::DRAFT
            ? Response::deny('Esta solicitação ainda é um rascunho.')
            : $update;
    }

    /** Envio: do discente ao orientador (rascunho) ou o final (review). */
    public function send(User $user, DefenseRequest $request): Response
    {
        if (! $request->trashed() && $request->status === DefenseRequestStatus::DRAFT && self::role($user, $request) === self::STUDENT) {
            return Response::allow();
        }

        return $this->review($user, $request);
    }

    /** Envio final, para a lista: orientador atual ou coordenação, uma vez. */
    public function review(User $user, DefenseRequest $request): Response
    {
        if ($request->trashed()) {
            return Response::deny('Esta solicitação foi arquivada.');
        }
        if ($request->status === DefenseRequestStatus::SUBMITTED) {
            return Response::deny('Esta solicitação já foi enviada à coordenação.');
        }

        return in_array(self::role($user, $request), [self::ADVISOR, self::ADMIN], true)
            ? Response::allow()
            : Response::deny('Só o orientador do discente ou a coordenação podem revisar e enviar esta solicitação.');
    }

    /** Repetir o e-mail à lista: quem pode enviar. Nulo = enviada antes de existir a lista. */
    public function notifyList(User $user, DefenseRequest $request): Response
    {
        if ($request->trashed() || ! $request->status->isSubmitted() || $request->list_notification === null) {
            return Response::deny('Esta solicitação não tem e-mail à lista pendente.');
        }

        return in_array(self::role($user, $request), [self::ADVISOR, self::ADMIN], true)
            ? Response::allow()
            : Response::deny('Só o orientador do discente ou a coordenação podem enviar à lista.');
    }

    /** CPF/Passaporte dos membros: só para quem edita (a coordenação também nas arquivadas). */
    public function viewDocuments(User $user, DefenseRequest $request): Response
    {
        return $user->is_admin ? Response::allow() : $this->update($user, $request);
    }

    public function archive(User $user, DefenseRequest $request): Response
    {
        if ($request->trashed()) {
            return Response::deny('Esta solicitação já está arquivada.');
        }

        return self::role($user, $request) !== null ? Response::allow() : Response::deny(self::ONLY_EDITORS.' arquivar esta solicitação.');
    }

    /** Restaurar: as mesmas pessoas que podem arquivar. */
    public function restore(User $user, DefenseRequest $request): Response
    {
        if (! $request->trashed()) {
            return Response::deny('Esta solicitação não está arquivada.');
        }

        return self::role($user, $request) !== null ? Response::allow() : Response::deny(self::ONLY_EDITORS.' restaurar esta solicitação.');
    }

    /** Apagar de vez: a coordenação sempre; discente e orientador, só enquanto não enviada. */
    public function forceDelete(User $user, DefenseRequest $request): Response
    {
        if ($user->is_admin) {
            return Response::allow();
        }
        if (self::role($user, $request) === null) {
            return Response::deny(self::ONLY_EDITORS.' apagar esta solicitação.');
        }

        return $request->status->isSubmitted()
            ? Response::deny('Depois de enviada, só a coordenação apaga de vez. Arquive em vez de apagar.')
            : Response::allow();
    }

    /** Papel da pessoa nesta solicitação; null = nenhum. Discente da própria defesa é sempre discente. */
    public static function role(User $user, DefenseRequest $request): ?string
    {
        return match (true) {
            $request->student_user_id !== null && $request->student_user_id === $user->id => self::STUDENT,
            self::isCurrentAdvisor($user, $request) => self::ADVISOR,
            (bool) $user->is_admin => self::ADMIN,
            default => null,
        };
    }

    /**
     * O orientador vem do cadastro atual (user_user), não da cópia gravada na abertura:
     * se a secretaria trocar o orientador, o novo assume.
     */
    public static function isCurrentAdvisor(User $user, DefenseRequest $request): bool
    {
        if (! $request->student) {
            return $request->advisor_user_id === $user->id;
        }

        return $request->student->advisors->contains('id', $user->id);
    }
}
