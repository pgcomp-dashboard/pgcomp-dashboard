<?php

namespace App\Domain\Alumni;

use Illuminate\Support\Collection;

/**
 * Indicadores do formulário de egressos. Recebe as respostas já filtradas (uma por egresso)
 * e conta em memória: são poucas centenas de linhas e as respostas estão em JSON.
 */
class AlumniDashboard
{
    private const IMPACT = [
        'promoted', 'led', 'patents', 'startups', 'coordinated_project', 'program_committee', 'journal_reviewer',
        'editorial_board', 'partnerships', 'social_products', 'innovation', 'research_development', 'teaching',
    ];

    private const RATINGS = ['training_rating', 'faculty_rating', 'environment_rating', 'impact_rating', 'work_rating'];

    /** @param  Collection<int, \App\Models\AlumniResponse>  $responses */
    public static function summarize(Collection $responses): array
    {
        $answers = $responses->pluck('data');
        $fields = collect(AlumniSurveyForm::fields())->keyBy('key');
        $working = $answers->filter(fn ($a) => in_array($a['occupation'] ?? null, AlumniSurveyForm::WORKING, true));
        $recommend = $answers->pluck('would_recommend')->filter();

        return [
            'total' => $answers->count(),
            'by_course' => self::count($answers, $fields['course']),
            'working' => $working->count(),
            'abroad' => $working->filter(fn ($a) => filled($a['work_country'] ?? null) && $a['work_country'] !== 'Brasil')->count(),
            'recommend' => ['yes' => $recommend->filter(fn ($v) => $v === AlumniSurveyForm::YES)->count(), 'answered' => $recommend->count()],
            'occupation' => self::count($answers, $fields['occupation']),
            'company_nature' => self::count($working, $fields['company_nature']),
            'salary' => collect($fields['salary_before']['options'])->map(fn ($band) => [
                'name' => $band,
                'before' => $working->where('salary_before', $band)->count(),
                'after' => $working->where('salary_after', $band)->count(),
            ])->values(),
            'ratings' => collect(self::RATINGS)->map(function ($key) use ($answers, $fields) {
                $values = $answers->pluck($key)->filter(fn ($v) => $v !== null);

                return ['key' => $key, 'label' => $fields[$key]['label'], 'average' => $values->isEmpty() ? null : round($values->avg(), 1), 'answered' => $values->count()];
            }),
            'impact' => collect(self::IMPACT)->map(fn ($key) => [
                'key' => $key,
                'label' => $fields[$key]['label'],
                'yes' => $answers->where($key, AlumniSurveyForm::YES)->count(),
            ]),
            'per_end_year' => $answers->countBy('end_year')->sortKeys()->map(fn ($total, $year) => ['year' => (int) $year, 'total' => $total])->values(),
        ];
    }

    /** Contagem por opção, na ordem do formulário; texto livre ("Outro: ...") soma em "Outro". */
    private static function count(Collection $answers, array $field): Collection
    {
        $values = $answers->pluck($field['key'])->filter();
        $rows = collect($field['options'])->map(fn ($option) => ['name' => $option, 'total' => $values->filter(fn ($v) => $v === $option)->count()]);
        if ($field['other'] ?? false) {
            $rows->push(['name' => 'Outro', 'total' => $values->reject(fn ($v) => in_array($v, $field['options'], true))->count()]);
        }

        return $rows->values();
    }
}
