<?php

namespace App\Domain\DefenseRequests;

use App\Models\User;

/**
 * Os 4 formulários de solicitação de banca do PGCOMP, conforme a Resolução nº 05/2026-PGCOMP
 * (formação e composição de bancas). Partiu dos Google Forms de pgcomp.ufba.br/apoio; onde
 * eles divergem da resolução, vale a resolução.
 *
 * É a única fonte da estrutura: a API devolve este schema, o front monta o wizard
 * (uma etapa por seção) e as respostas são validadas e gravadas a partir dele.
 *
 * Tipos de campo: text, textarea, date (Y-m-d), time (H:i), confirm (caixa "Sim")
 * e member (indicado para a banca: {user_id?, name, affiliation, lattes}).
 *
 * Banca (Art. 2º e 5º a 8º): o orientador preside e não é "indicado". A lista de indicados
 * é ordenada (o Colegiado respeita a ordem): titulares primeiro, depois suplentes. Os mínimos
 * de cada tipo estão em COMPOSITION e são conferidos por DefenseRequestRules::composition.
 *
 * Diferenças deliberadas do Google Form:
 * - Cada indicado é um campo só, com nome, afiliação e Lattes (ou ORCID/perfil) separados.
 * - Vagas não têm tipo fixo (externo/interno): a resolução fixa mínimos por banca.
 * - "Impactos" fica junto do trabalho, e orientação junto do discente.
 */
class DefenseRequestForms
{
    /**
     * Versão do schema abaixo, gravada em cada solicitação (`schema_version`).
     * Suba ao mudar campos: as respostas antigas continuam ligadas à versão em que foram feitas.
     */
    public const VERSION = 2;

    /** Art. 2º: pelo menos 5 indicados (doutores), dos quais ao menos 2 suplentes. */
    public const MIN_NOMINEES = 5;

    public const MIN_SUBSTITUTES = 2;

    /**
     * Arts. 5º a 8º. "titulares" = titulares indicados além do orientador (presidente);
     * "externos" = quantos desses titulares precisam ser externos ao PGCOMP. "Ao menos 1
     * docente do PGCOMP com voto" é cumprido pelo orientador (docente do portal).
     */
    public const COMPOSITION = [
        'masters_qualification' => ['article' => 'Art. 5º', 'titulares' => 2, 'externos' => 0],
        'masters_defense' => ['article' => 'Art. 6º', 'titulares' => 2, 'externos' => 1],
        'doctoral_qualification' => ['article' => 'Art. 7º', 'titulares' => 2, 'externos' => 1],
        'doctoral_defense' => ['article' => 'Art. 8º', 'titulares' => 3, 'externos' => 2],
    ];

    /** Vagas oferecidas (as primeiras são obrigatórias, conforme COMPOSITION/MIN_SUBSTITUTES). */
    private const TITULAR_SLOTS = 5;

    private const SUBSTITUTE_SLOTS = 4;

    /** Art. 3º: a sessão só ocorre 30 dias após a homologação; a data informada é prevista. */
    public const MIN_DAYS_AHEAD = 30;

    public const RESOLUTION = 'Resolução nº 05/2026-PGCOMP';

    public const STUDENT = 'Discente e orientação';

    public const WORK = 'Trabalho';

    public const COMMITTEE = 'Banca examinadora';

    public const SCHEDULE = 'Data e horário';

    public const CONFIRMATIONS = 'Confirmações';

    /** Tipo => [nível, etapa]. O front escolhe o tipo a partir do curso do discente. */
    public const TYPE_MATRIX = [
        'masters_qualification' => ['level' => 'mestrado', 'stage' => 'qualification'],
        'masters_defense' => ['level' => 'mestrado', 'stage' => 'defense'],
        'doctoral_qualification' => ['level' => 'doutorado', 'stage' => 'qualification'],
        'doctoral_defense' => ['level' => 'doutorado', 'stage' => 'defense'],
    ];

    public static function all(): array
    {
        $res = self::RESOLUTION;
        $forms = [
            'masters_qualification' => ['Qualificação de Mestrado', 'Composição de banca de qualificação de mestrado', 'qualificação de mestrado', false],
            'masters_defense' => ['Defesa de Mestrado', 'Composição de banca de defesa de mestrado', 'defesa de mestrado', true],
            'doctoral_qualification' => ['Qualificação de Doutorado', 'Composição de banca de qualificação de doutorado', 'qualificação de doutorado', false],
            'doctoral_defense' => ['Defesa de Doutorado', 'Composição de banca de defesa de doutorado', 'defesa de doutorado', true],
        ];

        $all = [];
        foreach ($forms as $type => [$label, $title, $what, $isDefense]) {
            $composition = self::COMPOSITION[$type];
            $all[$type] = [
                'label' => $label,
                'title' => $title,
                'composition' => $composition + [
                    'min_nominees' => self::MIN_NOMINEES,
                    'min_substitutes' => self::MIN_SUBSTITUTES,
                    'resolution' => $res,
                ],
                'fields' => [
                    ...self::header(),
                    ...self::work(withImpacts: $isDefense),
                    ...self::committee($composition['titulares']),
                    ...self::schedule($isDefense ? 'Data prevista da defesa' : 'Data prevista do exame', $isDefense ? 'Horário previsto da defesa' : 'Horário previsto do exame'),
                    ...self::confirmations($what, $isDefense),
                ],
            ];
        }

        return $all;
    }

    /** Indicados em ordem: titulares (os primeiros obrigatórios) e depois suplentes. */
    private static function committee(int $requiredTitulares): array
    {
        $fields = [];
        for ($i = 1; $i <= self::TITULAR_SLOTS; $i++) {
            $fields[] = self::member("member_{$i}", "Titular indicado {$i}", $i <= $requiredTitulares);
        }
        for ($i = 1; $i <= self::SUBSTITUTE_SLOTS; $i++) {
            $fields[] = self::member("substitute_{$i}", "Suplente indicado {$i}", $i <= self::MIN_SUBSTITUTES);
        }

        return $fields;
    }

    private static function confirmations(string $what, bool $isDefense): array
    {
        $res = self::RESOLUTION;
        $fields = [
            self::confirm('confirm_doctors', "Confirmo que todos os indicados são portadores do título de doutor (Art. 2º da {$res}).", true),
            self::confirm('confirm_affiliations', "Confirmo que informei a afiliação institucional e o Lattes de todos os indicados (ou ORCID/perfil institucional, para estrangeiros ou sem Lattes) (Art. 1º).", true),
            self::confirm('confirm_no_conflict', 'Confirmo que nenhum indicado é cônjuge, companheiro(a) ou parente até o 3º grau do discente, do orientador ou do coorientador, nem tem outro conflito de interesse com eles (Art. 10º).', true),
            self::confirm('confirm_full_text', 'Estou ciente de que devo enviar a versão integral do trabalho a todos os titulares e suplentes logo após a homologação pelo Colegiado (Art. 4º).', true),
        ];
        if ($isDefense) {
            $fields[] = self::confirm('confirm_english', 'Confirmo que o discente enviou para a secretaria (ceapg-ic@ufba.br) a declaração de aprovação no exame de proficiência em língua inglesa.', true);
            $fields[] = self::confirm('confirm_no_pending', 'Confirmo que o discente não possui qualquer pendência curricular para a defesa, e possui anuência da secretaria (ceapg-ic@ufba.br).', true);
            $fields[] = self::confirm('confirm_alumni_form', 'Confirmo que solicitei ao aluno(a) o preenchimento do Formulário do Egresso PGCOMP (https://pgcomp.ufba.br/egressos).', true);
        }
        $fields[] = self::confirm('confirm_co_advisor_joins', 'O coorientador participará da banca e da mesa de trabalhos, sem voto adicional enquanto o orientador votar (Art. 9º). Deixe desmarcado se não houver coorientador.', false);
        $fields[] = self::confirm('confirm_aware', "Estou ciente de que estas informações serão usadas pelo Colegiado para homologar a banca de {$what}, conforme a {$res}, e de que, se indeferida, devo enviar nova solicitação ajustada (Art. 2º, § 3º).", true);

        return $fields;
    }

    private static function field(string $key, string $label, string $type, bool $required, string $section, array $extra = []): array
    {
        return ['key' => $key, 'label' => $label, 'type' => $type, 'required' => $required, 'section' => $section] + $extra;
    }

    private static function header(): array
    {
        return [
            self::field('student_name', 'Nome do aluno', 'text', true, self::STUDENT),
            self::field('advisor', 'Orientador', 'text', true, self::STUDENT),
            self::field('co_advisor', 'Co-orientador', 'text', false, self::STUDENT),
        ];
    }

    private static function work(bool $withImpacts): array
    {
        $fields = [
            self::field('title', 'Título do trabalho', 'text', true, self::WORK),
            self::field('abstract', 'Resumo do trabalho', 'textarea', true, self::WORK),
            self::field('keywords', 'Palavras-chave', 'text', true, self::WORK, ['hint' => 'Separe com ponto e vírgula (Art. 1º, § 1º, II).']),
        ];
        if ($withImpacts) {
            $fields[] = self::field('impacts', 'Quais os principais impactos deste trabalho (social, tecnológico, científico, ambiental)?', 'textarea', true, self::WORK);
        }

        return $fields;
    }

    private static function member(string $key, string $label, bool $required): array
    {
        return self::field($key, $label, 'member', $required, self::COMMITTEE, [
            // Art. 1º: afiliação e Lattes de todo indicado (ORCID/perfil vale para estrangeiros).
            'lattes_required' => true,
            'substitute' => str_starts_with($key, 'substitute_'),
        ]);
    }

    private static function schedule(string $dateLabel, string $timeLabel): array
    {
        return [
            self::field('date', $dateLabel, 'date', true, self::SCHEDULE, [
                'hint' => 'Data prevista. A sessão só pode ocorrer ao menos '.self::MIN_DAYS_AHEAD.' dias depois da homologação pelo Colegiado (Art. 3º).',
            ]),
            self::field('time', $timeLabel, 'time', true, self::SCHEDULE),
        ];
    }

    private static function confirm(string $key, string $label, bool $required): array
    {
        return self::field($key, $label, 'confirm', $required, self::CONFIRMATIONS);
    }

    public static function types(): array
    {
        return array_keys(self::all());
    }

    public static function get(string $type): ?array
    {
        return self::all()[$type] ?? null;
    }

    /**
     * Regras de validação do Laravel (prefixadas por "data."). As confirmações são
     * declarações do orientador: quando o discente abre a solicitação, elas ficam de fora.
     */
    public static function rules(string $type, bool $withConfirmations = true): array
    {
        $rules = [];
        foreach (self::get($type)['fields'] ?? [] as $field) {
            $key = 'data.'.$field['key'];
            $base = $field['required'] ? ['required'] : ['nullable'];

            if ($field['type'] === 'confirm' && ! $withConfirmations) {
                continue;
            }

            if ($field['type'] === 'member') {
                $rules[$key] = [...$base, 'array'];
                $rules["$key.name"] = [...$base, 'string', 'max:255'];
                $rules["$key.affiliation"] = [$field['required'] ? 'required' : 'nullable', "required_with:$key.name", 'string', 'max:255'];
                $rules["$key.lattes"] = $field['lattes_required']
                    ? [$field['required'] ? 'required' : 'nullable', "required_with:$key.name", 'url', 'max:500']
                    : ['nullable', 'url', 'max:500'];
                // Só docente do cadastro (conferido em StoreDefenseRequest::after com mensagem por vaga).
                $rules["$key.user_id"] = ['nullable', 'integer'];

                continue;
            }

            $rules[$key] = array_merge($base, match ($field['type']) {
                'text' => ['string', 'max:500'],
                'textarea' => ['string', 'max:10000'],
                'date' => ['date_format:Y-m-d'],
                'time' => ['date_format:H:i'],
                'confirm' => $field['required'] ? ['accepted'] : ['boolean'],
            });
        }

        return $rules;
    }

    /** Nomes legíveis para as mensagens de erro. */
    public static function attributes(string $type): array
    {
        $names = [];
        foreach (self::get($type)['fields'] ?? [] as $field) {
            $names['data.'.$field['key']] = $field['label'];
            if ($field['type'] === 'member') {
                $names["data.{$field['key']}.name"] = "{$field['label']} (nome)";
                $names["data.{$field['key']}.affiliation"] = "{$field['label']} (afiliação)";
                $names["data.{$field['key']}.lattes"] = "{$field['label']} (Lattes/ORCID)";
            }
        }

        return $names;
    }

    /** Externo ao PGCOMP: não é docente do portal e a afiliação não é o PGCOMP. */
    public static function isExternal(array $member): bool
    {
        return empty($member['user_id']) && ! preg_match('/pgcomp/i', (string) ($member['affiliation'] ?? ''));
    }

    /** Nível do discente pelo nome do curso ("Mestrado"/"Doutorado"); null se não der para saber. */
    public static function levelOf(User $student): ?string
    {
        $course = mb_strtolower((string) $student->course?->name);

        return match (true) {
            str_contains($course, 'doutorado') => 'doutorado',
            str_contains($course, 'mestrado') => 'mestrado',
            default => null,
        };
    }

    /**
     * Mantém só as chaves do schema (descarta qualquer campo extra enviado).
     * Sem $withConfirmations (discente), as confirmações ficam desmarcadas: são do orientador.
     */
    public static function only(string $type, array $data, bool $withConfirmations = true): array
    {
        $result = [];
        foreach (self::get($type)['fields'] ?? [] as $field) {
            $value = $data[$field['key']] ?? null;
            $result[$field['key']] = match ($field['type']) {
                'confirm' => $withConfirmations && filter_var($value, FILTER_VALIDATE_BOOLEAN),
                'member' => is_array($value) && trim((string) ($value['name'] ?? '')) !== ''
                    ? [
                        'user_id' => isset($value['user_id']) ? (int) $value['user_id'] : null,
                        'name' => trim((string) $value['name']),
                        'affiliation' => trim((string) ($value['affiliation'] ?? '')),
                        'lattes' => ($value['lattes'] ?? null) ?: null,
                    ]
                    : null,
                default => $value,
            };
        }

        return $result;
    }
}
