<?php

namespace App\Services;

use App\Exceptions\AwardDuplicate;
use App\Models\Award;
use App\Models\AwardWinner;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Regras de duplicata de prêmio, num lugar só (cadastro, edição, importação,
 * reivindicação, sair do prêmio, exclusão de usuário e importadores futuros).
 *
 * - Duplicata: mesma chave (categoria + ano + nome do prêmio + concedente, se houver +
 *   identidades dos premiados). Barrada também pelo índice único em awards.duplicate_key.
 * - Duplicata parcial: mesma categoria e ano, com premiado em comum, sem ser duplicata.
 *
 * Decisão e consequências: docs/adr/0001-chave-de-duplicata-de-premios.md.
 */
class AwardDuplicateChecker
{
    /** Minúsculas, sem acentos e com espaços colapsados. */
    public static function normalize(?string $text): string
    {
        $ascii = Str::ascii((string) $text);

        return trim((string) preg_replace('/\s+/', ' ', mb_strtolower($ascii)));
    }

    /** Identidade do premiado: a conta, se vinculado; senão, tipo + nome normalizado. */
    public static function identity(?int $userId, string $recipientType, string $name): string
    {
        return $userId ? "u:{$userId}" : "n:{$recipientType}:" . self::normalize($name);
    }

    /**
     * @param iterable<AwardWinner|array{user_id?: int|null, recipient_type: string, name: string}> $winners
     * @return list<string> identidades únicas e ordenadas
     */
    public function identitiesOf(iterable $winners): array
    {
        $identities = [];
        foreach ($winners as $winner) {
            if ($winner instanceof AwardWinner) {
                $identities[] = self::identity($winner->user_id, $winner->recipient_type->value, $winner->name);
            } else {
                $userId = isset($winner['user_id']) ? (int) $winner['user_id'] : null;
                $identities[] = self::identity($userId, (string) $winner['recipient_type'], (string) $winner['name']);
            }
        }

        $identities = array_values(array_unique($identities));
        sort($identities);

        return $identities;
    }

    /**
     * Chave de duplicata. Sem nome do prêmio não há duplicata exata, e sem categoria
     * (prêmio a revisar) também não: nos dois casos a chave é null. O concedente só entra na
     * chave quando informado, o que mantém válidas as chaves dos prêmios sem concedente.
     * Entra pelo id: corrigir o nome dele não muda a chave.
     */
    public function keyFor(?int $categoryId, int $year, ?string $title, ?int $grantorId, array $identities): ?string
    {
        $normalizedTitle = self::normalize($title);
        if ($normalizedTitle === '' || $categoryId === null) {
            return null;
        }

        $grantorPart = $grantorId === null ? [] : ["g:{$grantorId}"];

        return hash('sha256', implode("\n", [$categoryId, $year, $normalizedTitle, ...$grantorPart, ...$identities]));
    }

    /**
     * Recusa duplicata sempre e duplicata parcial quando não confirmada.
     *
     * @throws AwardDuplicate
     */
    public function assertAccepted(
        int $categoryId,
        int $year,
        ?string $key,
        array $identities,
        ?int $exceptAwardId,
        bool $confirmSimilar,
    ): void {
        if ($key !== null && ($existingId = $this->awardIdWithKey($key, $exceptAwardId))) {
            throw AwardDuplicate::exact($existingId);
        }

        if ($confirmSimilar) {
            return;
        }

        $similar = $this->similarTo($categoryId, $year, $identities, $exceptAwardId);
        if ($similar->isNotEmpty()) {
            throw AwardDuplicate::similar($similar);
        }
    }

    /**
     * O prêmio a revisar não tem categoria e por isso escapa da chave e da duplicata parcial.
     * No cadastro manual ele é comparado pelo nome (CA-106 a CA-109): é recusado, sem como
     * confirmar, se quem cadastra é envolvido no que já existe e pode revisá-lo. Quem não é
     * envolvido não teria como resolver, então recebe o aviso de parecido.
     *
     * @throws AwardDuplicate
     */
    public function assertNotAwaitingReview(Award $draft, array $identities, bool $confirmSimilar): void
    {
        $toReview = $this->toReviewLike($draft, $identities);

        $same = $toReview->first(fn (Award $award) => self::normalize($award->title) === self::normalize($draft->title)
            && $award->grantor_id === $draft->grantor_id
            && ($award->user_id === $draft->user_id || $award->winners->contains('user_id', $draft->user_id)));
        if ($same) {
            throw AwardDuplicate::awaitingReview($same->id);
        }

        if ($toReview->isNotEmpty() && ! $confirmSimilar) {
            throw AwardDuplicate::similar(
                $toReview->concat($this->similarTo($draft->award_category_id, $draft->year, $identities)),
            );
        }
    }

    /** @return Collection<int, Award> a revisar, do mesmo ano e nome, com pelo menos um premiado em comum */
    private function toReviewLike(Award $draft, array $identities): Collection
    {
        $title = self::normalize($draft->title);
        if ($title === '') {
            return collect();
        }

        return Award::with('category', 'winners')
            ->toReview()
            ->where('year', $draft->year)
            ->orderBy('id')
            ->get()
            ->filter(fn (Award $award) => array_intersect($this->identitiesOf($award->winners), $identities) !== []
                && (self::isNamed($award, $title, '')
                    || self::isNamed($draft, self::normalize($award->title), (string) $award->grantor?->name)))
            ->values();
    }

    public function awardIdWithKey(string $key, ?int $exceptAwardId = null): ?int
    {
        return Award::query()
            ->where('duplicate_key', $key)
            ->when($exceptAwardId, fn ($q) => $q->whereKeyNot($exceptAwardId))
            ->value('id');
    }

    /**
     * Prêmios (confirmados ou a revisar) do ano com o mesmo nome já normalizado, do mais antigo
     * ao mais novo. É o casamento do Lattes (CA-57 a CA-60); nome vazio não casa com nada.
     *
     * O Lattes costuma trazer o evento dentro do nome ("Best Paper – SBES 2024"). Por isso, o
     * prêmio com concedente casa pelo nome junto do concedente. Só o nome, que se repete entre
     * eventos, não basta: ver isNamed().
     *
     * @param string $promoter entidade promotora informada pelo Lattes
     * @param bool $anyGrantor aceita também o mesmo nome de qualquer concedente (para oferecer, não para vincular)
     * @return Collection<int, Award> com os premiados
     */
    public function awardsNamed(int $year, string $normalizedTitle, string $promoter = '', bool $anyGrantor = false): Collection
    {
        if ($normalizedTitle === '') {
            return collect();
        }

        return Award::with('winners')
            ->where('year', $year)
            ->whereNotNull('title')
            ->orderBy('id')
            ->get()
            ->filter(fn (Award $award) => self::isNamed($award, $normalizedTitle, $promoter)
                || ($anyGrantor && self::normalize($award->title) === $normalizedTitle))
            ->values();
    }

    /**
     * O mesmo nome basta se o prêmio não tem concedente, se ainda está a revisar (o nome é o do
     * Lattes, sem separar o evento), se o nome já cita o concedente ou se a entidade é a mesma.
     */
    private static function isNamed(Award $award, string $normalizedTitle, string $promoter): bool
    {
        $words = fn (?string $text) => self::words($text, $award->year);
        $grantor = $words($award->grantor?->name);

        if (self::normalize($award->title) === $normalizedTitle) {
            return $grantor === ''
                || $award->isToReview()
                || $words($promoter) === $grantor
                || str_contains(" {$words($award->title)} ", " {$grantor} ");
        }

        return $grantor !== '' && $words($award->fullName()) === $words($normalizedTitle);
    }

    /** Só as palavras do texto normalizado, sem pontuação e sem o ano do prêmio. */
    private static function words(?string $text, int $year): string
    {
        $words = preg_split('/[^a-z0-9]+/', self::normalize($text), -1, PREG_SPLIT_NO_EMPTY);

        return implode(' ', array_filter($words, fn (string $word) => $word !== (string) $year));
    }

    /** @return Collection<int, Award> mesma categoria e ano, com pelo menos um premiado em comum */
    public function similarTo(int $categoryId, int $year, array $identities, ?int $exceptAwardId = null): Collection
    {
        return Award::with('category', 'winners')
            ->where('award_category_id', $categoryId)
            ->where('year', $year)
            ->when($exceptAwardId, fn ($q) => $q->whereKeyNot($exceptAwardId))
            ->orderBy('id')
            ->get()
            ->filter(fn (Award $award) => array_intersect($this->identitiesOf($award->winners), $identities) !== [])
            ->values();
    }

    public static function isDuplicateKeyViolation(QueryException $e): bool
    {
        return ($e->errorInfo[1] ?? null) === 1062 && str_contains($e->getMessage(), 'duplicate_key');
    }

    /**
     * Recalcula a chave a partir do que está gravado, quando a identidade de um
     * premiado mudou sem edição do prêmio (sair, reivindicar, usuário excluído).
     *
     * Se a chave nova coincidir com a de outro prêmio, o mais antigo fica com ela
     * e o mais novo fica sem chave, marcado como possível duplicata do mais antigo.
     * Depois, reavalia os prêmios que estavam marcados como duplicata deste.
     */
    public function refresh(Award $award): void
    {
        DB::transaction(function () use ($award) {
            $this->refreshOne($award);

            Award::query()
                ->where('possible_duplicate_of', $award->id)
                ->get()
                ->each(fn (Award $dependent) => $this->refreshOne($dependent));
        });
    }

    /** Reavalia os prêmios marcados como possível duplicata do prêmio informado. */
    public function refreshDependentsOf(int $awardId): void
    {
        Award::query()
            ->where('possible_duplicate_of', $awardId)
            ->get()
            ->each(fn (Award $dependent) => $this->refreshOne($dependent));
    }

    /** @param iterable<int> $awardIds */
    public function refreshMany(iterable $awardIds): void
    {
        Award::query()->whereKey(collect($awardIds)->all())->orderBy('id')->get()
            ->each(fn (Award $award) => $this->refresh($award));
    }

    private function refreshOne(Award $award): void
    {
        $award->load('winners');
        $key = $this->keyFor(
            $award->award_category_id,
            $award->year,
            $award->title,
            $award->grantor_id,
            $this->identitiesOf($award->winners),
        );

        $holder = $key === null
            ? null
            : Award::query()->where('duplicate_key', $key)->whereKeyNot($award->id)->first();

        if ($holder && $holder->id < $award->id) {
            $award->forceFill(['duplicate_key' => null, 'possible_duplicate_of' => $holder->id])->save();

            return;
        }

        if ($holder) {
            // Este é o mais antigo: assume a chave, e o outro passa a ser a possível duplicata.
            $holder->forceFill(['duplicate_key' => null, 'possible_duplicate_of' => $award->id])->save();
        }

        $award->forceFill(['duplicate_key' => $key, 'possible_duplicate_of' => null])->save();
    }
}
