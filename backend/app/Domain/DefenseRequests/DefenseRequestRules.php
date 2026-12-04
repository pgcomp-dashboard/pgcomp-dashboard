<?php

namespace App\Domain\DefenseRequests;

use App\Enums\UserType;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Regras de conteúdo da solicitação de banca. Rodam duas vezes: no StoreDefenseRequest
 * (resposta rápida na tela) e no DefenseRequestWorkflow, dentro da transação com lock,
 * que é a conferência que vale (o cadastro pode ter mudado entre as duas).
 *
 * Cada regra devolve uma lista de [campo, mensagem]; vazia = ok.
 */
class DefenseRequestRules
{
    /** Discente só para si; docente só para o próprio orientando; coordenação para qualquer um. */
    public static function access(User $actor, User $student): array
    {
        if ($actor->id === $student->id || $actor->is_admin || $student->advisors()->whereKey($actor->id)->exists()) {
            return [];
        }

        return [['student_user_id', 'Você só pode abrir solicitação para os seus orientandos.']];
    }

    /** Para sair do rascunho: o acesso e um orientador no cadastro. Não vale na revisão. */
    public static function opening(User $actor, User $student): array
    {
        return self::access($actor, $student) ?: self::hasAdvisor($actor, $student);
    }

    public static function hasAdvisor(User $actor, User $student): array
    {
        return $student->advisors()->exists() ? [] : [[
            'student_user_id',
            $actor->id === $student->id
                ? 'Seu cadastro não tem orientador vinculado. Peça à secretaria para vincular antes de abrir a solicitação.'
                : "{$student->name} está sem orientador vinculado. Vincule um orientador antes de enviar a solicitação.",
        ]];
    }

    /** O tipo de banca precisa ser do nível do curso do discente. */
    public static function level(User $student, string $type): array
    {
        $level = DefenseRequestForms::levelOf($student);
        if ($level && DefenseRequestForms::TYPE_MATRIX[$type]['level'] !== $level) {
            return [['type', "O discente é do {$level}; escolha uma banca de {$level}."]];
        }

        return [];
    }

    /**
     * Ninguém em duas vagas; coorientador fora; orientador no máximo uma vez e só como
     * titular; user_id só de docente; todo membro com Lattes, ORCID ou perfil.
     */
    public static function committee(User $student, string $type, array $data): array
    {
        $errors = [];
        $advisors = $student->advisors()->get();
        $coAdvisors = $student->coadvisors()->get();
        $members = self::members($type, $data);
        $professors = User::query()->whereIn('id', $members->pluck('value.user_id')->filter()->all())->get()->keyBy('id');

        $seen = [];
        $advisorSlot = null;
        foreach ($members as ['field' => $field, 'value' => $value]) {
            $person = empty($value['user_id']) ? null : $professors->get((int) $value['user_id']);
            $attribute = "data.{$field['key']}";

            if (! empty($value['user_id']) && $person?->type !== UserType::PROFESSOR) {
                $errors[] = [$attribute, "{$field['label']}: só docentes do cadastro podem ser escolhidos."];

                continue;
            }
            if ($person) {
                $value['name'] = $person->name;
            }

            if (CommitteeMember::isOneOf($value, $coAdvisors)) {
                $errors[] = [$attribute, "{$field['label']}: o coorientador já participa e não ocupa vaga da banca."];

                continue;
            }

            $identities = CommitteeMember::identities($value);
            $other = collect($identities)->map(fn ($i) => $seen[$i] ?? null)->filter()->first();
            if ($other) {
                $errors[] = [$attribute, "{$field['label']}: esta pessoa já está em outra vaga ({$other})."];

                continue;
            }

            if (CommitteeMember::isOneOf($value, $advisors)) {
                if ($field['substitute']) {
                    $errors[] = [$attribute, "{$field['label']}: o orientador só pode ocupar vaga de titular."];

                    continue;
                }
                if ($advisorSlot) {
                    $errors[] = [$attribute, "{$field['label']}: já há orientador na banca ({$advisorSlot})."];

                    continue;
                }
                $advisorSlot = $field['label'];
                // Digitado à mão, o orientador também leva as marcas do cadastro.
                foreach ($advisors as $advisor) {
                    if (CommitteeMember::isOneOf($value, collect([$advisor]))) {
                        $identities = [...$identities, ...CommitteeMember::identities(CommitteeMember::fromUser($advisor))];
                    }
                }
            }
            $seen += array_fill_keys($identities, $field['label']);

            if (empty($value['lattes']) && ! CommitteeMember::orcid($value)) {
                $errors[] = ["{$attribute}.lattes", "{$field['label']}: ".CommitteeMember::MISSING_PROFILE];
            }
        }

        return $errors;
    }

    /**
     * Composição mínima da Resolução nº 05/2026 (Art. 2º e 5º a 8º): pelo menos 5 indicados
     * além do orientador, 2 deles suplentes; o mínimo de titulares (o orientador, quando está
     * na banca, é um deles) e de externos; e ao menos 1 titular do PGCOMP.
     */
    public static function composition(User $student, string $type, array $data): array
    {
        $rule = DefenseRequestForms::COMPOSITION[$type];
        $advisors = $student->advisors()->get();
        $members = self::members($type, $data)
            ->map(fn ($m) => $m + ['advisor' => CommitteeMember::isOneOf($m['value'], $advisors)]);
        $nominees = $members->where('advisor', false);
        $titulares = $members->where('field.substitute', false);
        $substitutes = $nominees->where('field.substitute', true)->count();
        $externos = $titulares->where('advisor', false)->filter(fn ($m) => CommitteeMember::isExternal($m['value']))->count();

        $errors = [];
        if ($nominees->count() < DefenseRequestForms::MIN_NOMINEES) {
            $missing = DefenseRequestForms::MIN_NOMINEES - $nominees->count();
            $errors[] = ['data.committee', 'Indique pelo menos '.DefenseRequestForms::MIN_NOMINEES." pessoas além do orientador (titulares + suplentes); falta(m) {$missing}."];
        }
        if ($substitutes < DefenseRequestForms::MIN_SUBSTITUTES) {
            $errors[] = ['data.committee', 'Indique pelo menos '.DefenseRequestForms::MIN_SUBSTITUTES.' suplentes.'];
        }
        if ($titulares->count() < $rule['titulares']) {
            $errors[] = ['data.committee', "Esta banca precisa de pelo menos {$rule['titulares']} titulares; há {$titulares->count()}."];
        }
        if ($externos < $rule['externos']) {
            $errors[] = ['data.committee', "Esta banca precisa de pelo menos {$rule['externos']} titular(es) externo(s) ao PGCOMP; há {$externos}."];
        }
        if ($titulares->count() === $externos) {
            $errors[] = ['data.committee', 'Sem o orientador na banca, inclua pelo menos 1 titular do PGCOMP.'];
        }

        return $errors;
    }

    /** Vagas preenchidas, na ordem do formulário: [{field, value}]. */
    private static function members(string $type, array $data): Collection
    {
        return collect(DefenseRequestForms::get($type)['fields'])
            ->where('type', 'member')
            ->filter(fn ($f) => CommitteeMember::isFilled($data[$f['key']] ?? null))
            ->map(fn ($f) => ['field' => $f, 'value' => $data[$f['key']]])
            ->values();
    }

    /**
     * Data passada é recusada (hoje vale, no fuso da Bahia). Menos de 30 dias (Art. 3º) não
     * bloqueia: o wizard avisa e o Colegiado decide.
     */
    public static function schedule(array $data): array
    {
        $date = $data['date'] ?? null;
        if (is_string($date) && strtotime($date) !== false && date('Y-m-d', strtotime($date)) < now(DefenseRequestForms::TIMEZONE)->toDateString()) {
            return [['data.date', 'A data prevista já passou. Escolha hoje ou uma data futura.']];
        }

        return [];
    }

    /** Abertura: acesso primeiro (se falhar, o resto não importa), depois nível e banca. */
    public static function forOpen(User $actor, User $student, string $type, array $data): array
    {
        return self::opening($actor, $student) ?: self::content($student, $type, $data);
    }

    /** Rascunho: acesso e nível; o conteúdo só é conferido ao enviar. */
    public static function forDraft(User $actor, User $student, string $type): array
    {
        return self::access($actor, $student) ?: self::level($student, $type);
    }

    /**
     * Enviar ou alterar uma já gravada: nível e banca (o acesso é da policy).
     *
     * @param  string|null  $keptDate  data já enviada: mantida igual, vale mesmo que já tenha passado
     */
    public static function forReview(User $student, string $type, array $data, ?string $keptDate = null): array
    {
        return self::content($student, $type, $data, $keptDate);
    }

    private static function content(User $student, string $type, array $data, ?string $keptDate = null): array
    {
        return [
            ...self::level($student, $type),
            ...self::committee($student, $type, $data),
            ...self::composition($student, $type, $data),
            ...($keptDate !== null && ($data['date'] ?? null) === $keptDate ? [] : self::schedule($data)),
        ];
    }

    public static function assert(array $errors): void
    {
        if ($errors === []) {
            return;
        }
        $messages = [];
        foreach ($errors as [$attribute, $message]) {
            $messages[$attribute][] = $message;
        }

        throw ValidationException::withMessages($messages);
    }
}
