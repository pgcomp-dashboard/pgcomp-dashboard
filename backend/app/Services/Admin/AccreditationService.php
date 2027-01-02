<?php

namespace App\Services\Admin;

use App\Enums\PublisherType;
use App\Models\Configuration;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class AccreditationService
{
    private function missingScoreHint(float $score, float $minimum): ?string
    {
        if ($score >= $minimum) {
            return null;
        }

        $format = fn (float $value): string => rtrim(rtrim(number_format($value, 2, ',', '.'), '0'), ',');

        if ($score <= 0) {
            return "Precisa de pelo menos {$format($minimum)} pontos.";
        }

        return "Precisa de mais {$format($minimum - $score)} pontos para chegar a {$format($minimum)}.";
    }

    /** Basta cumprir um dos dois mínimos. */
    private function missingJournalsHint(int $missingA1A4, int $missingA1A2): ?string
    {
        if ($missingA1A4 <= 0 || $missingA1A2 <= 0) {
            return null;
        }

        $articles = $missingA1A4 === 1 ? 'artigo' : 'artigos';

        return "Precisa de mais {$missingA1A4} {$articles} em periódico A1-A4 ou mais {$missingA1A2} em A1-A2.";
    }

    /** Textos só da tela: `reasons` também vai no e-mail de alerta. */
    private function zeroScoreReason(User $user): ?string
    {
        if ((float) $user->total_score > 0) {
            return null;
        }

        $total = (int) $user->period_productions;
        if ($total === 0) {
            return $user->lattes_xml_uploaded_at
                ? 'Ainda não há produções no período.'
                : 'O Lattes ainda não foi enviado e não há produções no período.';
        }

        $withPublisher = (int) $user->productions_with_publisher;
        $withQualis = (int) $user->productions_with_qualis;
        $details = array_filter([
            'sem veículo vinculado' => $total - $withPublisher,
            'em veículo sem Qualis' => $withPublisher - $withQualis,
            'com Qualis que não pontua' => $withQualis,
        ]);

        return 'As produções do período ainda não pontuam: '.collect($details)
            ->map(fn (int $count, string $label) => "{$count} {$label}")
            ->implode(', ').'.';
    }

    /**
     * @param int|null $year1
     * @param int|null $year2
     * @return Collection
     */
    public function getAccreditationRanking($year1 = null, $year2 = null)
    {
        $rules = Configuration::get('accreditation', 'rules', [
            'initial_year' => date("Y"),
            'final_year' => date("Y"),
            'is_pq_required' => false,
            'is_senior_required' => false,
            'min_journals_a1a2' => 0,
            'min_journals' => 0,
            'min_score' => 0,
        ]);

        $year1 = $year1 ?? ($rules['initial_year'] ?? date("Y"));
        $year2 = $year2 ?? ($rules['final_year'] ?? date("Y"));
        $isPqRequired = $rules['is_pq_required'] ?? false;
        $minJournals = $rules['min_journals'] ?? 0;
        $minJournalsA1A2 = $rules['min_journals_a1a2'] ?? 0;
        $minScore = $rules['min_score'] ?? 0;
        $isSeniorRequired = $rules['is_senior_required'] ?? false;

        $query = User::professors()
            ->select([
                'users.id as user_id',
                'users.name',
                'users.email',
                'users.category',
                'users.lattes_url',
                'users.pq',
                'users.is_senior',
                'lattes_xml_uploaded_at',
                DB::raw('SUM(COALESCE(stratum_qualis.score, 0)) as total_score'),
                DB::raw('GROUP_CONCAT(CONCAT(publishers.publisher_type, ":", stratum_qualis.code)) as qualis_data'),
                DB::raw('COUNT(productions.id) as period_productions'),
                DB::raw('COUNT(publishers.id) as productions_with_publisher'),
                DB::raw('COUNT(stratum_qualis.id) as productions_with_qualis'),
            ])
            ->leftJoin('users_productions', 'users.id', '=', 'users_productions.users_id')
            ->leftJoin('productions', function($join) use ($year1, $year2) {
                $join->on('users_productions.productions_id', '=', 'productions.id')
                    ->whereBetween('productions.year', [$year1, $year2]);
            })
            ->leftJoin('publishers', 'productions.publisher_id', '=', 'publishers.id')
            ->leftJoin('stratum_qualis', 'publishers.stratum_qualis_id', '=', 'stratum_qualis.id')
            ->groupBy('users.id', 'users.name', 'users.category', 'users.lattes_url', 'users.pq', 'users.is_senior')
            ->orderBy('total_score', 'desc');

        $ranking = $query->get();

        return $ranking->map(function ($user) use ($isPqRequired, $isSeniorRequired, $minJournalsA1A2, $minJournals, $minScore) {
            $dataList = $user->qualis_data ? explode(',', $user->qualis_data) : [];
            $fullBreakdown = array_count_values($dataList);

            // Calculate A1-A4 journal-only count
            $a1A4Count = 0;
            foreach (['A1', 'A2', 'A3', 'A4'] as $code) {
                $a1A4Count += ($fullBreakdown["journal:{$code}"] ?? 0);
            }

            // Calculate A1-A2 journal-only count
            $a1A2Count = 0;
            foreach (['A1', 'A2'] as $code) {
                $a1A2Count += ($fullBreakdown["journal:{$code}"] ?? 0);
            }


            // Create qualis_breakdown for the response (A1-A4 should include only journals)
            $breakdown = [];
            $breakdown_a1a2 = [];
            foreach ($fullBreakdown as $key => $count) {
                // key is "publisher_type:code"
                if (strpos($key, ':') !== false) {
                    [$type, $code] = explode(':', $key);

                    // Only include journals with Qualis A1, A2, A3, or A4 in the breakdown
                    if ($type === 'journal' && in_array($code, ['A1', 'A2', 'A3', 'A4'])) {
                        $breakdown[$code] = ($breakdown[$code] ?? 0) + $count;
                        if(in_array($code, ['A1', 'A2'])){
                            $breakdown_a1a2[$code] = ($breakdown_a1a2[$code] ?? 0) + $count;
                        }
                    }
                }
            }

            $isAccredited = false;
            $reasons = [];

            $meetsScore = $user->total_score >= $minScore;
            $meetsJournals = $a1A4Count >= $minJournals;
            $meetsJournalsA1A2 = $a1A2Count >= $minJournalsA1A2;
            $isPqAndRequired = $isPqRequired && $user->pq;
            $isSeniorAndRequired = $isSeniorRequired && $user->is_senior;

            if ($meetsScore && ($meetsJournals || $meetsJournalsA1A2)) {
                $isAccredited = true;
            } elseif ($isPqAndRequired) {
                $isAccredited = true;
            } elseif ($isSeniorAndRequired) {
                $isAccredited = true;
            } else {
                if (!$meetsScore) {
                    $reasons[] = "Pontuação insuficiente ({$user->total_score} < {$minScore})";
                }
                if (!$meetsJournals && !$meetsJournalsA1A2) {
                    $reasons[] = "Publicações insuficientes A1-A4 ({$a1A4Count} < {$minJournals}), A1-A2 ({$a1A2Count} < {$minJournalsA1A2})";
                }
                if ($isPqRequired && !$user->pq) {
                    $reasons[] = 'Não é bolsista PQ';
                }
                if ($isSeniorRequired && !$user->is_senior) {
                    $reasons[] = 'Não é docente sênior';
                }
            }

            $user->is_accredited = $isAccredited;
            $user->reasons = $reasons;
            $user->status_hints = array_values(array_filter([
                $this->zeroScoreReason($user),
                ...($isAccredited ? [] : [
                    $this->missingScoreHint((float) $user->total_score, (float) $minScore),
                    $this->missingJournalsHint((int) $minJournals - $a1A4Count, (int) $minJournalsA1A2 - $a1A2Count),
                ]),
            ]));
            $user->total_score = (float) $user->total_score;
            $user->a1_a4_count = $a1A4Count;
            $user->a1_a2_count = $a1A2Count;
            $user->qualis_breakdown = $breakdown;
            $user->qualis_breakdown_a1a2 = $breakdown_a1a2;

            unset($user->qualis_data); // No need to send the raw string

            return $user;
        });
    }

    /**
     * @param int $userId
     * @param int|null $year1
     * @param int|null $year2
     * @return array
     */
    public function getAccreditationUserDetails($userId, $year1 = null, $year2 = null)
    {
        $rules = Configuration::get('accreditation', 'rules', [
            'initial_year' => date("Y") - 4,
            'final_year' => date("Y") - 1,
            'is_pq_required' => false,
            'is_senior_required' => false,
            'min_journals_a1a2' => 0,
            'min_journals' => 0,
            'min_score' => 0,
        ]);

        $year1 = $year1 ?? $rules['initial_year'];
        $year2 = $year2 ?? $rules['final_year'];
        $isPqRequired = $rules['is_pq_required'] ?? false;
        $isSeniorRequired = $rules['is_senior_required'] ?? false;
        $minJournals = $rules['min_journals'] ?? 0;
        $minJournalsA1A2 = $rules['min_journals_a1a2'] ?? 0;
        $minScore = $rules['min_score'] ?? 0;

        $user = User::professors()
            ->with(['writerOf' => function ($query) use ($year1, $year2) {
                $query->whereBetween('year', [$year1, $year2])
                    ->with(['publisher.stratumQualis'])
                    ->orderBy('year', 'desc');
            }])
            ->findOrFail($userId);

        $productions = $user->writerOf->map(function ($production) {
            $qualis = $production->publisher->stratumQualis ?? null;
            $production->code = $qualis->code ?? 'N/I';
            $production->publisher_type = $production->publisher->publisher_type ?? null;
            $production->score = (float) ($qualis->score ?? 0);
            return $production;
        });

        $totalScore = (float) $productions->sum('score');

        // qualisBreakdown for the UI (A1-A4 should include only journals)
        $qualisBreakdownA1A4 = [];
        $qualisBreakdownA1A2 = [];
        foreach ($productions as $p) {
            $type = $p->publisher_type instanceof PublisherType ? $p->publisher_type->value : $p->publisher_type;
            if ($type === 'journal' && in_array($p->code, ['A1', 'A2', 'A3', 'A4'])) {
                $qualisBreakdownA1A4[$p->code] = ($qualisBreakdownA1A4[$p->code] ?? 0) + 1;
                if ($type === 'journal' && in_array($p->code, ['A1', 'A2'])) {
                $qualisBreakdownA1A2[$p->code] = ($qualisBreakdownA1A2[$p->code] ?? 0) + 1;
            }
            }
        }

        // a1A4Count for the rule (only journals)
        $a1A4Count = $productions->filter(function($p) {
            return in_array($p->code, ['A1', 'A2', 'A3', 'A4']) && $p->publisher_type === 'journal';
        })->count();

        $a1A2Count = $productions->filter(function($p) {
            return in_array($p->code, ['A1', 'A2']) && $p->publisher_type === 'journal';
        })->count();

        $isAccredited = false;
        $reasons = [];

        $meetsScore = $totalScore >= $minScore;
        $meetsJournals = $a1A4Count >= $minJournals;
        $meetsJournalsA1A2 = $a1A2Count >= $minJournalsA1A2;
        $isPqAndRequired = $isPqRequired && $user->pq;
        $isSeniorAndRequired = $isSeniorRequired && $user->is_senior;

        if ($meetsScore && ($meetsJournals || $meetsJournalsA1A2)) {
            $isAccredited = true;
        } elseif ($isPqAndRequired) {
            $isAccredited = true;
        } elseif ($isSeniorAndRequired) {
            $isAccredited = true;
        } else {
            if (!$meetsScore) {
                $reasons[] = "Pontuação insuficiente ({$totalScore} < {$minScore})";
            }
            if (!$meetsJournals && !$meetsJournalsA1A2) {
                $reasons[] = "Publicações insuficientes A1-A4 ({$a1A4Count} < {$minJournals}), A1-A2 ({$a1A2Count} < {$minJournalsA1A2})";
            }
            if ($isPqRequired && !$user->pq) {
                $reasons[] = 'Não é bolsista PQ';
            }
            if ($isSeniorRequired && !$user->is_senior) {
                $reasons[] = 'Não é docente sênior';
            }
        }

        return [
            'user_id' => $user->id,
            'name' => $user->name,
            'category' => $user->category,
            'lattes_url' => $user->lattes_url,
            'pq' => $user->pq,
            'is_senior' => $user->is_senior,
            'total_score' => $totalScore,
            'a1_a4_count' => $a1A4Count,
            'a1_a2_count' => $a1A2Count,
            'qualis_breakdown' => 1,
            'qualis_breakdown_a1a2' => 1,
            'is_accredited' => $isAccredited,
            'reasons' => $reasons,
            'productions' => $productions,
            'rules' => $rules,
            'lattes_xml_uploaded_at' => $user->lattes_xml_uploaded_at
        ];
    }
}
