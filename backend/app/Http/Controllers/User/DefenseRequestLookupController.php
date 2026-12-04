<?php

namespace App\Http\Controllers\User;

use App\Domain\DefenseRequests\CommitteeMember;
use App\Domain\DefenseRequests\DefenseRequestForms;
use App\Enums\DefenseRequestStatus;
use App\Enums\UserType;
use App\Http\Controllers\Controller;
use App\Models\DefenseRequest;
use App\Models\ExternalMember;
use App\Models\User;
use App\Support\Orcid;
use Illuminate\Http\Request;

/**
 * Buscas que deixam o wizard de banca quase sem digitação.
 * - students: o próprio discente, ou os orientandos do docente, com nível (pelo curso),
 *   orientador e coorientador já vinculados.
 * - members: docentes do PGCOMP (dados do cadastro), membros externos cadastrados e os
 *   que só aparecem em bancas anteriores. Nunca traz CPF/Passaporte.
 */
class DefenseRequestLookupController extends Controller
{
    public function students(Request $request)
    {
        $me = $request->user();

        // O discente só pode abrir solicitação para si mesmo.
        if ($me->type === UserType::STUDENT) {
            return response()->json(['data' => [$this->studentPayload($me->load(['course', 'advisors', 'coadvisors']), $me)]]);
        }

        // O docente só abre para os próprios orientandos; a busca filtra entre eles.
        $q = trim((string) $request->query('q', ''));
        $students = $me->advisedes()
            ->where('users.type', UserType::STUDENT)
            ->whereNull('users.defended_at')
            ->with(['course', 'advisors', 'coadvisors'])
            ->when($q !== '', fn ($query) => $query->where('users.name', 'like', '%'.addcslashes($q, '%_\\').'%'))
            ->orderBy('users.name')
            ->limit(50)
            ->get();

        return response()->json(['data' => $students->map(fn (User $s) => $this->studentPayload($s, $me))]);
    }

    /** Coordenação: qualquer discente ativo. */
    public function allStudents(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $students = User::query()
            ->where('type', UserType::STUDENT)
            ->whereNull('defended_at')
            ->with(['course', 'advisors', 'coadvisors'])
            ->when($q !== '', fn ($query) => $query->where('name', 'like', '%'.addcslashes($q, '%_\\').'%'))
            ->orderBy('name')
            ->limit(50)
            ->get();

        return response()->json(['data' => $students->map(fn (User $s) => $this->studentPayload($s, $request->user()))]);
    }

    public function members(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $matches = fn (string $name) => $q === '' || mb_stripos($name, $q) !== false;

        $professors = User::query()
            ->where('type', UserType::PROFESSOR)
            ->when($q !== '', fn ($query) => $query->where('name', 'like', "%{$q}%"))
            ->orderBy('name')
            ->limit(15)
            ->get()
            ->map(fn (User $u) => CommitteeMember::fromUser($u) + ['source' => 'pgcomp'])
            ->toBase();

        // Cadastro de externos (quem foi digitado à mão em qualquer banca).
        $registered = ExternalMember::query()
            ->when($q !== '', fn ($query) => $query->where('name', 'like', '%'.addcslashes($q, '%_\\').'%'))
            ->orderBy('name')
            ->limit(15)
            ->get()
            ->map(fn (ExternalMember $m) => $m->toMember() + ['source' => 'external'])
            ->toBase();

        // Bancas anteriores ao cadastro: quem ainda não está nele.
        $seen = array_fill_keys($registered->flatMap(fn ($m) => CommitteeMember::identities($m))->all(), true);
        // Só enviadas, ou as que a própria pessoa edita: rascunho de outra não é fonte.
        $me = $request->user();
        $mine = [$me->id, ...$me->advisedes()->pluck('users.id')];
        $previous = DefenseRequest::query()
            ->where(fn ($query) => $query->where('status', DefenseRequestStatus::SUBMITTED)->orWhereIn('student_user_id', $mine))
            ->latest('id')
            ->limit(300)
            ->pluck('data')
            ->flatMap(fn ($data) => collect($data)->filter(fn ($v) => CommitteeMember::isFilled($v) && empty($v['user_id'])))
            ->filter(fn ($m) => $matches($m['name']))
            ->filter(function ($m) use (&$seen) {
                $identities = CommitteeMember::identities($m);
                $new = array_intersect_key($seen, array_flip($identities)) === [];
                $seen += array_fill_keys($identities, true);

                return $new;
            })
            ->take(10)
            ->map(fn ($m) => [
                'user_id' => null,
                'name' => $m['name'],
                'affiliation' => $m['affiliation'] ?? '',
                'lattes' => $m['lattes'] ?? null,
                'email' => $m['email'] ?? null,
                'orcid' => Orcid::normalize($m['orcid'] ?? null),
                'source' => 'previous',
            ])
            ->values();

        return response()->json(['data' => $professors->concat($registered)->concat($previous)->values()]);
    }

    private function studentPayload(User $student, User $me): array
    {
        $person = fn (?User $u) => $u ? ['id' => $u->id, 'name' => $u->name] : null;
        return [
            'id' => $student->id,
            'name' => $student->name,
            'registration' => $student->registration,
            'level' => DefenseRequestForms::levelOf($student),
            'advisor' => $person($student->advisors->sortBy('id')->first()),
            'co_advisor' => $person($student->coadvisors->first()),
            // Como entram numa vaga: o orientador vem sugerido como Titular 1.
            'advisors' => $student->advisors->sortBy('id')->map(fn (User $u) => CommitteeMember::fromUser($u))->values(),
            'co_advisors' => $student->coadvisors->sortBy('id')->map(fn (User $u) => CommitteeMember::fromUser($u))->values(),
            'is_mine' => $student->advisors->contains('id', $me->id),
        ];
    }
}
