<?php

namespace App\Services;

use App\Enums\LattesAwardItemStatus;
use App\Models\Award;
use App\Models\LattesAwardItem;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Revisão do prêmio a revisar (docs/spec-premios-lattes.md, RF-16 e RF-17):
 * descartar e "É este prêmio?". A confirmação é a edição (AwardService::update).
 */
class AwardReviewService
{
    public function __construct(private AwardService $awards)
    {
    }

    /**
     * Descarta o prêmio a revisar. Os itens do Lattes de todos os premiados que entraram
     * nele pela importação passam a descartados e não voltam (CA-63, CA-79).
     */
    public function discard(Award $award): void
    {
        DB::transaction(function () use ($award) {
            $award = $this->assertToReview(
                $this->lock($award)->get($award->id),
                'Só prêmios a revisar podem ser descartados. Para um prêmio confirmado, use a exclusão.',
            );

            LattesAwardItem::query()
                ->where('award_id', $award->id)
                ->where('status', LattesAwardItemStatus::IN_AWARD)
                ->update(['status' => LattesAwardItemStatus::DISCARDED]);

            $this->awards->delete($award);
        });
    }

    /**
     * Candidatos de "É este prêmio?" (CA-83): prêmios do mesmo ano, exceto o próprio, em que
     * orientador, coorientador, orientandos ou coorientandos das pessoas de referência são
     * premiados vinculados, mais os que casam por ano + nome normalizado (CA-60).
     *
     * @param iterable<User> $people
     * @return Collection<int, Award>
     */
    public function candidatesFor(Award $award, iterable $people): Collection
    {
        if (! $award->isToReview()) {
            throw ValidationException::withMessages(['award' => 'Só prêmios a revisar têm candidatos.']);
        }

        $peopleIds = collect($people)->pluck('id')->all();
        $relatedIds = DB::table('user_user')->whereIn('student_user_id', $peopleIds)->pluck('professor_user_id')
            ->merge(DB::table('user_user')->whereIn('professor_user_id', $peopleIds)->pluck('student_user_id'))
            ->unique()
            ->all();

        $sameYear = Award::query()->where('year', $award->year)->whereKeyNot($award->id);

        $byRelation = $relatedIds === [] ? collect() : (clone $sameYear)
            ->whereHas('winners', fn ($q) => $q->whereIn('user_id', $relatedIds))
            ->pluck('id');

        $title = AwardDuplicateChecker::normalize($award->title);
        $byTitle = $title === '' ? collect() : (clone $sameYear)->whereNotNull('title')->get(['id', 'title'])
            ->filter(fn (Award $other) => AwardDuplicateChecker::normalize($other->title) === $title)
            ->pluck('id');

        return Award::with('category', 'winners')
            ->whereKey($byRelation->merge($byTitle)->unique()->values()->all())
            ->orderByDesc('id')
            ->get();
    }

    /**
     * "É este, me incluir" (CA-84 a CA-87): o usuário passa a ser premiado vinculado do
     * candidato e sai do prêmio a revisar, que é removido se ficar sem premiado vinculado.
     * O item do Lattes dele passa a apontar para o candidato.
     */
    public function include(Award $toReview, Award $candidate, User $user): Award
    {
        DB::transaction(function () use ($toReview, $candidate, $user) {
            // As checagens só valem com os dois prêmios travados: duas inclusões simultâneas
            // se enfileiram, e a segunda vê o que a primeira gravou (CA-84, CA-85).
            $locked = $this->lock($toReview, $candidate);
            $toReview = $this->assertToReview($locked->get($toReview->id), 'Este prêmio não está mais a revisar.');
            $candidate = $locked->get($candidate->id, $candidate);

            if ($candidate->hasLinkedWinner($user)) {
                throw ValidationException::withMessages(['candidate' => 'Você já é premiado neste prêmio.']);
            }

            if (! $this->candidatesFor($toReview, [$user])->contains('id', $candidate->id)) {
                throw ValidationException::withMessages([
                    'candidate' => 'Este prêmio não está entre os candidatos do prêmio a revisar.',
                ]);
            }

            $this->awards->joinAsWinner($candidate, $user);

            $toReview->winners()->where('user_id', $user->id)->delete();
            LattesAwardItem::query()
                ->where('user_id', $user->id)
                ->where('award_id', $toReview->id)
                ->update(['award_id' => $candidate->id, 'status' => LattesAwardItemStatus::IN_AWARD]);

            if (! $toReview->winners()->whereNotNull('user_id')->exists()) {
                $this->awards->delete($toReview);
            }
        });

        return $candidate->fresh()->load('category', 'user', 'winners');
    }

    /**
     * Trava os prêmios até o fim da transação (em ordem de id, para não haver impasse) e devolve
     * o estado atual deles. Deve ser a primeira leitura da transação.
     *
     * @return Collection<int, Award> indexada pelo id; prêmio já removido não vem
     */
    private function lock(Award ...$awards): Collection
    {
        return Award::query()
            ->whereKey(array_map(fn (Award $award) => $award->id, $awards))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
    }

    /** Recusa a ação se o prêmio já foi confirmado ou removido, para não desfazer isso (CA-78). */
    private function assertToReview(?Award $award, string $message): Award
    {
        if (! $award?->isToReview()) {
            throw ValidationException::withMessages(['award' => $message]);
        }

        return $award;
    }
}
