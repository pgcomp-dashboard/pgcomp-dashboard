<?php

namespace App\Domain\DefenseRequests;

use App\Enums\UserType;
use App\Models\ExternalMember;
use App\Models\User;
use App\Models\UserEmail;
use App\Support\Orcid;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Cadastro de membros externos. A mesma pessoa (e-mail ou ORCID) entra uma vez só, e cada
 * registro só é alterado por quem o cadastrou: nos outros casos o que foi digitado vale
 * apenas na banca em edição, e quem digitou é avisado (KEPT / PROFESSOR).
 */
class ExternalMembers
{
    public const CREATED = 'created';

    public const UPDATED = 'updated';

    /** Já existe, cadastrado por outra pessoa (ou dados de dois registros): nada foi alterado. */
    public const KEPT = 'kept';

    /** E-mail ou ORCID de um docente do portal: não vira externo. */
    public const PROFESSOR = 'professor';

    /** @return array{outcome: string, member: ?ExternalMember} */
    public function save(User $actor, array $input): array
    {
        $values = [
            'name' => trim($input['name']),
            'affiliation' => trim($input['affiliation']),
            'lattes' => ($input['lattes'] ?? null) ?: null,
            'email' => CommitteeMember::email($input['email']),
            'orcid' => Orcid::normalize($input['orcid'] ?? null),
        ];
        // ORCID posto no lugar do Lattes também identifica a pessoa.
        $values['orcid'] ??= Orcid::normalize($values['lattes']);

        if ($this->isProfessor($values)) {
            return ['outcome' => self::PROFESSOR, 'member' => null];
        }

        try {
            return DB::transaction(fn () => $this->write($actor, $values, $input['external_member_id'] ?? null), 3);
        } catch (UniqueConstraintViolationException) {
            // Duas pessoas (ou um duplo clique) gravaram ao mesmo tempo: agora o registro existe.
            return DB::transaction(fn () => $this->write($actor, $values, $input['external_member_id'] ?? null), 3);
        }
    }

    private function write(User $actor, array $values, ?int $id): array
    {
        $matches = ExternalMember::query()
            ->where('email', $values['email'])
            ->when($values['orcid'], fn ($q, $orcid) => $q->orWhere('orcid', $orcid))
            ->lockForUpdate()->get();

        // Correção do próprio registro (ex.: e-mail digitado errado): vem com o id, e ainda é a mesma pessoa.
        $picked = $id ? ExternalMember::whereKey($id)->lockForUpdate()->first() : null;
        if ($picked && ! $matches->contains('id', $picked->id)
            && array_intersect(CommitteeMember::identities($picked->toMember()), CommitteeMember::identities($values)) !== []) {
            $matches->push($picked);
        }

        if ($matches->isEmpty()) {
            return ['outcome' => self::CREATED, 'member' => ExternalMember::create($values + ['created_by_user_id' => $actor->id])];
        }

        $member = $matches->first();
        if ($matches->count() > 1 || $member->created_by_user_id !== $actor->id) {
            return ['outcome' => self::KEPT, 'member' => $matches->count() > 1 ? null : $member];
        }
        $member->update($values);

        return ['outcome' => self::UPDATED, 'member' => $member];
    }

    private function isProfessor(array $values): bool
    {
        $owners = UserEmail::where('email', $values['email'])->pluck('user_id');
        $candidates = User::where('type', UserType::PROFESSOR)
            ->where(fn ($q) => $q->where('email', $values['email'])->orWhereIn('id', $owners)
                ->when($values['orcid'], fn ($q) => $q->orWhere(fn ($q) => $q->whereNotNull('orcid')->where('orcid', '!=', ''))))
            ->get(['id', 'email', 'orcid']);

        return $candidates->contains(fn (User $u) => $owners->contains($u->id)
            || CommitteeMember::email($u->email) === $values['email']
            || ($values['orcid'] && Orcid::normalize($u->orcid) === $values['orcid']));
    }
}
