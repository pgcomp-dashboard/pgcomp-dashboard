<?php

namespace App\Domain\Alumni;

use App\Enums\UserType;
use App\Models\User;
use Illuminate\Validation\Rule;

/**
 * Formulário "EGRESSOS PGCOMP", trazido do Google Form da coordenação. Perguntas e opções
 * mantêm a redação original (inclusive as faixas salariais, que pulam de "1 e 2" para "3 e 4").
 *
 * É a única fonte da estrutura: a API devolve este schema, o front monta a página e as
 * respostas são validadas e gravadas a partir dele. O valor de uma resposta é o texto da
 * opção escolhida.
 *
 * Tipos de campo: text, email, year, choice (uma opção; `other` aceita texto livre),
 * select (uma opção, lista longa), combo (lista com busca que também aceita texto livre),
 * multi (várias opções) e scale (inteiro de 0 a 10).
 *
 * `when` liga um campo, ou uma seção inteira, à resposta de outro campo. Campo que não se
 * aplica não é validado e é gravado como null.
 *
 * Diferenças deliberadas do Google Form:
 * - O orientador é escolhido entre os docentes cadastrados no portal (o Form pedia o nome digitado
 *   e apontava para a lista do site). Quem teve orientador que não está mais no portal digita o nome.
 * - Início e fim do curso são anos (o Form pedia uma data completa para a pergunta "Ano de...").
 * - A agência de fomento só aparece, e passa a ser obrigatória, para quem foi bolsista.
 * - As seções "Dados acadêmicos atuais" e "Dados profissionais atuais" só aparecem para quem
 *   estuda ou trabalha. No Form, "natureza da empresa" era obrigatória até para quem não trabalha.
 * - A seção de atuação recente se chamava "Overview dos últimos dois anos" e pedia, na
 *   instrução, os últimos 5 anos. Ficou a instrução.
 */
class AlumniSurveyForm
{
    /** Versão do schema, gravada em cada resposta (`schema_version`). Suba ao mudar campos. */
    public const VERSION = 1;

    public const TITLE = 'Egressos PGCOMP';

    public const DESCRIPTION = 'Prezado egresso, parabéns pela sua defesa. O PGCOMP gostaria de coletar algumas informações que irão ajudar o programa em relação ao seu impacto social. Qualquer dúvida, contate-nos através do pgcomp@ufba.br.';

    public const YES = 'Sim';

    public const NO = 'Não';

    public const STUDYING = ['Só estudo', 'Trabalho e estudo'];

    public const WORKING = ['Só trabalho', 'Trabalho e estudo'];

    private const QUALIS = ['A1', 'A2', 'A3', 'A4', 'B1', 'B2', 'B3', 'B4', 'C', 'Sem qualis'];

    private const SALARY = [
        'Menos de 1 salário mínimo',
        'Entre 1 e 2 salários mínimos',
        'Entre 3 e 4 salários mínimos',
        'Entre 4 e 5 salários mínimos',
        'Mais de 5 salários mínimos',
    ];

    public static function schema(): array
    {
        return [
            'version' => self::VERSION,
            'title' => self::TITLE,
            'description' => self::DESCRIPTION,
            'sections' => self::sections(),
        ];
    }

    public static function sections(): array
    {
        $studying = ['field' => 'occupation', 'in' => self::STUDYING];
        $working = ['field' => 'occupation', 'in' => self::WORKING];

        return [
            self::section('identification', 'Você e o seu curso', null, null, [
                self::text('full_name', 'Nome completo'),
                self::field('ufba_email', 'email', 'E-mail ufba (ainda que não esteja mais ativo)'),
                self::field('alternative_email', 'email', 'E-mail alternativo (para futuros contatos, caso necessário)'),
                self::field('advisor_name', 'combo', 'Nome completo do orientador') + [
                    'options' => self::advisors(),
                    'help' => 'Escolha na lista de docentes do programa. Se o seu orientador não aparecer, digite o nome.',
                ],
                self::choice('course', 'Seu curso no PGCOMP:', ['Mestrado', 'Doutorado']),
                self::field('start_year', 'year', 'Ano de início do seu curso:'),
                self::field('end_year', 'year', 'Ano de fim do seu curso:'),
                self::choice('research_line', 'Linha de pesquisa que cursou:', ['Computação Aplicada', 'Engenharia de Software', 'Sistemas Computacionais']),
                self::select('area', 'Área que cursou:', [
                    'Redes de Computadores e Sistemas Distribuídos',
                    'Sistemas de Informação, Banco de Dados e Web',
                    'Ciência de Dados',
                    'Engenharia de Software',
                    'Interação Humano-Computador e Informática & Educação',
                    'Sistemas Computacionais de Tempo Real',
                    'Inteligência Computacional e Otimização',
                    'Computação Visual',
                    'Lógica',
                    'Teoria dos Grafos e combinatória',
                ]),
                self::yesNo('had_scholarship', 'Você foi bolsista no PGCOMP?'),
                self::choice('scholarship_agency', 'Se foi bolsista, qual a agência de financiamento?', ['CNPq', 'CAPES', 'FAPESB', 'Empresa privada', 'Internacional'], other: true)
                    + ['when' => ['field' => 'had_scholarship', 'in' => [self::YES]]],
                self::choice('dedication', 'Sua dedicação ao PGCOMP foi:', ['Tempo total', 'Tempo parcial']),
                self::scale('training_rating', 'Como você avalia a formação que você recebeu no PGCOMP?', 'Muito ruim', 'Muito boa'),
                self::yesNo('met_expectations', 'Sua formação no PGCOMP atendeu às expectativas?'),
                self::choice('occupation', 'Qual sua ocupação atual?', ['Só estudo', 'Só trabalho', 'Trabalho e estudo', 'Não estudo e nem trabalho']),
            ]),
            self::section('study', 'Dados acadêmicos atuais', 'Se atualmente você estuda, então responda às perguntas abaixo:', $studying, [
                self::choice('current_course', 'Qual seu curso atual?', ['Mestrado', 'Doutorado', 'Pós-doutorado'], required: false),
                self::select('study_country', 'País em que estuda atualmente:', Countries::ALL, required: false),
                self::yesNo('current_scholarship', 'Atualmente, você é bolsista?', required: false),
                self::text('study_institution', 'Instituição em que estuda atualmente:', required: false),
            ]),
            self::section('work', 'Dados profissionais atuais', 'Se atualmente você trabalha, então responda às perguntas abaixo:', $working, [
                self::select('work_country', 'Em qual país que você trabalha atualmente?', Countries::ALL, required: false),
                self::choice('company_nature', 'Qual a natureza da empresa em que você trabalha atualmente?', ['Universidade pública', 'Universidade privada', 'Empresa pública', 'Empresa privada'], other: true),
                self::select('years_at_company', 'Há quantos anos você trabalha nessa empresa?', ['Menos de um 1 ano', '1 ano', '2 anos', '3 anos', '4 anos', '5 anos', 'Mais de 5 anos'], required: false),
                self::field('roles', 'multi', 'Qual(is) função(ões) ou cargos você exerce atualmente?', false)
                    + ['options' => ['Professor', 'Diretor', 'Gerente', 'Técnico', 'Desenvolvedor', 'Pesquisador', 'Analista', 'Engenheiro', 'Consultor', 'Administrador']],
                self::scale('role_strategic_rating', 'O quão estratégico é o cargo que você exerce para a empresa?', 'Pouco estratégico', 'Muito estratégico', required: false),
                self::select('salary_before', 'Qual sua faixa salarial antes do PGCOMP?', self::SALARY, required: false),
                self::select('salary_after', 'Qual sua faixa salarial depois do PGCOMP?', self::SALARY, required: false),
            ]),
            self::section('recent', 'Atuação nos últimos 5 anos', 'Responda sobre sua atuação profissional/acadêmica referente aos últimos 5 anos.', null, [
                self::yesNo('promoted', 'Você ascendeu de cargo ou função após conclusão do curso no PGCOMP?'),
                self::yesNo('led', 'Você exerceu função de liderança?'),
                self::field('journal_qualis', 'multi', 'Marque todos os estratos qualis CAPES dos periódicos científicos em que você já publicou.', false) + ['options' => self::QUALIS],
                self::field('conference_qualis', 'multi', 'Marque todos os estratos qualis CAPES de conferências científicas em que você já publicou.', false) + ['options' => self::QUALIS],
                self::yesNo('patents', 'Você criou patentes?'),
                self::yesNo('startups', 'Você criou empresas ou startups?'),
                self::yesNo('coordinated_project', 'Você coordenou algum projeto de pesquisa ou desenvolvimento?'),
                self::yesNo('program_committee', 'Fez parte de comitê de programa de conferências científicas?'),
                self::yesNo('journal_reviewer', 'Atuou como revisor de periódicos científicos?'),
                self::yesNo('editorial_board', 'Atuou como membro de corpo editorial em periódicos?'),
                self::yesNo('partnerships', 'Manteve parcerias com empresas, ONGs ou governos?'),
                self::yesNo('social_products', 'Desenvolveu produtos com objetivos sociais?'),
                self::yesNo('innovation', 'Desenvolveu atividades de inovação?'),
                self::yesNo('research_development', 'Desenvolveu atividades de pesquisa e desenvolvimento?'),
                self::yesNo('teaching', 'Desenvolveu atividades de ensino?'),
            ]),
            self::section('feedback', 'Sua visão sobre o PGCOMP', 'Responda aos itens a seguir, fornecendo seu feedback sobre o PGCOMP', null, [
                self::scale('faculty_rating', 'Como você avalia o corpo docente do PGCOMP?', 'Muito ruim', 'Muito bom', required: false),
                self::scale('environment_rating', 'Como você avalia o ambiente de pesquisa do PGCOMP?', 'Muito ruim', 'Muito bom', required: false),
                self::scale('impact_rating', 'Como você avalia o impacto, na sua atuação profissional, da formação que você recebeu do PGCOMP?', 'Pouco impacto', 'Alto impacto', required: false),
                self::scale('work_rating', 'Como você avalia o desenvolvimento do seu trabalho no PGCOMP?', 'Muito ruim', 'Muito bom', required: false),
                self::yesNo('would_recommend', 'Você recomendaria o PGCOMP?', required: false),
            ]),
        ];
    }

    /** Todos os campos, em ordem, cada um com o `when` herdado da seção. */
    public static function fields(): array
    {
        $fields = [];
        foreach (self::sections() as $section) {
            foreach ($section['fields'] as $field) {
                $field['when'] ??= $section['when'];
                $fields[] = $field;
            }
        }

        return $fields;
    }

    /** O campo se aplica a estas respostas? */
    public static function applies(array $field, array $data): bool
    {
        $when = $field['when'] ?? null;

        return ! $when || in_array($data[$when['field']] ?? null, $when['in'], true);
    }

    /** Regras de validação para estas respostas (os campos que não se aplicam ficam de fora). */
    public static function rules(array $data): array
    {
        $year = (int) date('Y');
        $rules = [];
        foreach (self::fields() as $field) {
            if (! self::applies($field, $data)) {
                continue;
            }
            $key = 'data.'.$field['key'];
            $type = match ($field['type']) {
                'text', 'combo' => ['string', 'max:255'],
                'email' => ['string', 'email', 'max:255'],
                'year' => ['integer', 'between:1970,'.$year],
                'choice' => $field['other'] ? ['string', 'max:255'] : ['string', Rule::in($field['options'])],
                'select' => ['string', Rule::in($field['options'])],
                'multi' => ['array'],
                'scale' => ['integer', 'between:0,10'],
            };
            $rules[$key] = [$field['required'] ? 'required' : 'nullable', ...$type];
            if ($field['type'] === 'multi') {
                $rules[$key.'.*'] = ['string', 'distinct', Rule::in($field['options'])];
            }
        }
        // É a chave que identifica o egresso entre respostas: precisa ser o endereço da UFBA.
        $rules['data.ufba_email'][] = 'regex:/@([a-z0-9-]+\.)*ufba\.br$/i';
        $rules['data.end_year'][] = 'gte:data.start_year';

        return $rules;
    }

    public static function messages(): array
    {
        return [
            'data.ufba_email.regex' => 'Informe o seu e-mail da UFBA (termina em ufba.br).',
            'data.end_year.gte' => 'O ano de fim não pode ser anterior ao ano de início.',
        ];
    }

    /** Nomes legíveis para as mensagens de erro. */
    public static function attributes(): array
    {
        $names = [];
        foreach (self::fields() as $field) {
            $names['data.'.$field['key']] = '"'.rtrim($field['label'], ':').'"';
            $names['data.'.$field['key'].'.*'] = '"'.rtrim($field['label'], ':').'"';
        }

        return $names;
    }

    /** Mantém só as chaves do schema; campo que não se aplica ou veio vazio vira null. */
    public static function only(array $data): array
    {
        $result = [];
        foreach (self::fields() as $field) {
            $value = self::applies($field, $data) ? ($data[$field['key']] ?? null) : null;
            $result[$field['key']] = match (true) {
                $value === null, $value === '', $value === [] => null,
                $field['type'] === 'multi' => array_values((array) $value),
                in_array($field['type'], ['year', 'scale'], true) => (int) $value,
                default => trim((string) $value),
            };
        }

        return $result;
    }

    /** Docentes cadastrados no portal, em ordem alfabética. */
    private static function advisors(): array
    {
        return User::where('type', UserType::PROFESSOR)->orderBy('name')->pluck('name')->unique()->values()->all();
    }

    private static function section(string $key, string $title, ?string $help, ?array $when, array $fields): array
    {
        return compact('key', 'title', 'help', 'when', 'fields');
    }

    private static function field(string $key, string $type, string $label, bool $required = true): array
    {
        return compact('key', 'type', 'label', 'required');
    }

    private static function text(string $key, string $label, bool $required = true): array
    {
        return self::field($key, 'text', $label, $required);
    }

    private static function choice(string $key, string $label, array $options, bool $required = true, bool $other = false): array
    {
        return self::field($key, 'choice', $label, $required) + compact('options', 'other');
    }

    private static function yesNo(string $key, string $label, bool $required = true): array
    {
        return self::choice($key, $label, [self::YES, self::NO], $required);
    }

    private static function select(string $key, string $label, array $options, bool $required = true): array
    {
        return self::field($key, 'select', $label, $required) + compact('options');
    }

    private static function scale(string $key, string $label, string $low, string $high, bool $required = true): array
    {
        return self::field($key, 'scale', $label, $required) + compact('low', 'high');
    }
}
