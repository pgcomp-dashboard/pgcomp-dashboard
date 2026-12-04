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
 * e member (pessoa da banca, ver CommitteeMember).
 *
 * Banca (Art. 2º e 5º a 8º): o orientador vem sugerido como Titular 1 e pode sair. Ele não é
 * "indicado": com ele, são 5 indicados + o orientador (6 nomes). A lista de indicados é
 * ordenada (o Colegiado respeita a ordem): titulares primeiro, depois suplentes. Os mínimos
 * de cada tipo estão em COMPOSITION e são conferidos por DefenseRequestRules::composition.
 *
 * Diferenças deliberadas do Google Form:
 * - Cada pessoa é um campo só, com nome, afiliação, Lattes (ou perfil), e-mail, ORCID e documento separados.
 * - Vagas não têm tipo fixo (externo/interno): a resolução fixa mínimos por banca.
 * - "Impactos" fica junto do trabalho, e orientação junto do discente.
 */
class DefenseRequestForms
{
    /**
     * Versão do schema abaixo, gravada em cada solicitação (`schema_version`).
     * Suba ao mudar campos: as respostas antigas continuam ligadas à versão em que foram feitas.
     * v3: saem confirm_co_advisor_joins e confirm_aware (quem já as gravou continua abrindo).
     * v4: o orientador ocupa vaga de titular (antes era implícito) e toda pessoa tem e-mail, ORCID e documento.
     */
    public const VERSION = 4;

    /** Art. 2º: pelo menos 5 indicados (doutores) além do orientador, dos quais ao menos 2 suplentes. */
    public const MIN_NOMINEES = 5;

    public const MIN_SUBSTITUTES = 2;

    /**
     * Arts. 5º a 8º. "titulares" = total de titulares, contando o orientador quando ele está
     * na banca; "externos" = quantos desses precisam ser externos ao PGCOMP. "Ao menos 1
     * docente do PGCOMP com voto" é o orientador ou, sem ele, outro titular do PGCOMP.
     */
    public const COMPOSITION = [
        'masters_qualification' => ['titulares' => 3, 'externos' => 0],
        'masters_defense' => ['titulares' => 3, 'externos' => 1],
        'doctoral_qualification' => ['titulares' => 3, 'externos' => 1],
        'doctoral_defense' => ['titulares' => 4, 'externos' => 2],
    ];

    /** Vagas oferecidas (as primeiras são obrigatórias, conforme COMPOSITION/MIN_SUBSTITUTES). */
    private const TITULAR_SLOTS = 6;

    private const SUBSTITUTE_SLOTS = 4;

    /**
     * Art. 3º: a sessão só ocorre 30 dias após a homologação; a data informada é prevista.
     * Prazo menor só gera aviso na tela (DefenseRequestRules::schedule barra data passada).
     */
    public const MIN_DAYS_AHEAD = 30;

    /** Fuso das datas da banca (a aplicação roda em UTC). */
    public const TIMEZONE = 'America/Bahia';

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
        $forms = [
            'masters_qualification' => ['Qualificação de Mestrado', 'Composição de banca de qualificação de mestrado', false],
            'masters_defense' => ['Defesa de Mestrado', 'Composição de banca de defesa de mestrado', true],
            'doctoral_qualification' => ['Qualificação de Doutorado', 'Composição de banca de qualificação de doutorado', false],
            'doctoral_defense' => ['Defesa de Doutorado', 'Composição de banca de defesa de doutorado', true],
        ];

        $all = [];
        foreach ($forms as $type => [$label, $title, $isDefense]) {
            $composition = self::COMPOSITION[$type];
            $all[$type] = [
                'label' => $label,
                'title' => $title,
                'composition' => $composition + [
                    'min_nominees' => self::MIN_NOMINEES,
                    'min_substitutes' => self::MIN_SUBSTITUTES,
                ],
                'fields' => [
                    ...self::header(),
                    ...self::work(withImpacts: $isDefense),
                    ...self::committee($composition['titulares']),
                    ...self::schedule($isDefense ? 'Data prevista da defesa' : 'Data prevista do exame', $isDefense ? 'Horário previsto da defesa' : 'Horário previsto do exame'),
                    ...self::confirmations($isDefense),
                ],
            ];
        }

        return $all;
    }

    /** Em ordem: titulares (os primeiros obrigatórios) e depois suplentes. */
    private static function committee(int $requiredTitulares): array
    {
        $fields = [];
        for ($i = 1; $i <= self::TITULAR_SLOTS; $i++) {
            $fields[] = self::member("member_{$i}", "Titular {$i}", $i <= $requiredTitulares);
        }
        for ($i = 1; $i <= self::SUBSTITUTE_SLOTS; $i++) {
            $fields[] = self::member("substitute_{$i}", "Suplente {$i}", $i <= self::MIN_SUBSTITUTES);
        }

        return $fields;
    }

    private static function confirmations(bool $isDefense): array
    {
        $fields = [
            self::confirm('confirm_doctors', 'Confirmo que todos os indicados são portadores do título de doutor.', true),
            self::confirm('confirm_affiliations', 'Confirmo que informei a afiliação institucional, o e-mail e o Lattes de todos os indicados (para estrangeiros ou sem Lattes, o ORCID ou o perfil institucional), além do ORCID de quem possui.', true),
            self::confirm('confirm_no_conflict', 'Confirmo que nenhum indicado é cônjuge, companheiro(a) ou parente até o 3º grau do discente, do orientador ou do coorientador, nem tem outro conflito de interesse com eles.', true),
            self::confirm('confirm_full_text', 'Estou ciente de que devo enviar a versão integral do trabalho a todos os titulares e suplentes logo após a homologação pelo Colegiado.', true),
        ];
        if ($isDefense) {
            $fields[] = self::confirm('confirm_english', 'Confirmo que o discente enviou para a secretaria (ceapg-ic@ufba.br) a declaração de aprovação no exame de proficiência em língua inglesa.', true);
            $fields[] = self::confirm('confirm_no_pending', 'Confirmo que o discente não possui qualquer pendência curricular para a defesa, e possui anuência da secretaria (ceapg-ic@ufba.br).', true);
            $fields[] = self::confirm('confirm_alumni_form', 'Confirmo que solicitei ao aluno(a) o preenchimento do Formulário do Egresso PGCOMP (https://pgcomp.ufba.br/egressos).', true);
        }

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
            self::field('keywords', 'Palavras-chave', 'text', true, self::WORK, ['hint' => 'Separe com ponto e vírgula.']),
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
                'hint' => 'Data prevista. A sessão só pode ocorrer ao menos '.self::MIN_DAYS_AHEAD.' dias depois da homologação pelo Colegiado.',
            ]),
            self::field('time', $timeLabel, 'time', true, self::SCHEDULE),
        ];
    }

    private static function confirm(string $key, string $label, bool $required): array
    {
        return self::field($key, $label, 'confirm', $required, self::CONFIRMATIONS);
    }

    /** @return list<string> vagas da banca (iguais em todos os tipos) */
    public static function memberKeys(): array
    {
        return array_column(array_filter(self::committee(0), fn ($f) => $f['type'] === 'member'), 'key');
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
                $rules += CommitteeMember::personRules($field['required'], "$key.");
                $rules["$key.document"] = ['nullable', 'string', 'max:40'];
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

    /** Rascunho: nada é obrigatório; só o formato (tamanho e tipo) é conferido. */
    public static function draftRules(string $type): array
    {
        $rules = [];
        foreach (self::get($type)['fields'] ?? [] as $field) {
            $key = 'data.'.$field['key'];
            if ($field['type'] === 'member') {
                $rules[$key] = ['nullable', 'array'];
                foreach (['name', 'affiliation', 'email', 'orcid'] as $part) {
                    $rules["$key.$part"] = ['nullable', 'string', 'max:255'];
                }
                $rules["$key.lattes"] = ['nullable', 'string', 'max:500'];
                $rules["$key.document"] = ['nullable', 'string', 'max:40'];
                $rules["$key.user_id"] = $rules["$key.external_member_id"] = ['nullable', 'integer'];

                continue;
            }
            $rules[$key] = ['nullable', ...match ($field['type']) {
                'text' => ['string', 'max:500'],
                'textarea' => ['string', 'max:10000'],
                'confirm' => ['boolean'],
                default => ['string', 'max:20'],
            }];
        }

        return $rules;
    }

    /**
     * Frases das confirmações que mudaram desde a versão em que foram marcadas: quem abre uma
     * solicitação já enviada vê o que o orientador declarou na época. (Na v2 a frase terminava
     * com a citação do artigo, que não é mais exibida.)
     */
    public static function confirmationLabels(int $version): array
    {
        return $version >= 4 ? [] : [
            'confirm_affiliations' => 'Confirmo que informei a afiliação institucional e o Lattes de todos os indicados (ou ORCID/perfil institucional, para estrangeiros ou sem Lattes).',
        ];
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
                $names["data.{$field['key']}.lattes"] = "{$field['label']} (Lattes)";
                $names["data.{$field['key']}.email"] = "{$field['label']} (e-mail)";
                $names["data.{$field['key']}.orcid"] = "{$field['label']} (ORCID)";
                $names["data.{$field['key']}.document"] = "{$field['label']} (CPF/Passaporte)";
            }
        }

        return $names;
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
    public static function only(string $type, array $data, bool $withConfirmations = true, bool $draft = false): array
    {
        $result = [];
        foreach (self::get($type)['fields'] ?? [] as $field) {
            $value = $data[$field['key']] ?? null;
            $result[$field['key']] = match ($field['type']) {
                'confirm' => $withConfirmations && filter_var($value, FILTER_VALIDATE_BOOLEAN),
                'member' => $draft ? CommitteeMember::toDraft($value) : CommitteeMember::toStore($value),
                default => $value,
            };
        }

        return $result;
    }
}
