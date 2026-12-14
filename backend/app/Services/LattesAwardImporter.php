<?php

namespace App\Services;

use App\Domain\Lattes\LattesZipXml;
use App\Enums\AwardRecipientType;
use App\Enums\AwardSource;
use App\Enums\AwardStatus;
use App\Enums\LattesAwardItemStatus;
use App\Enums\UserType;
use App\Models\Award;
use App\Models\AwardInclusionNotice;
use App\Models\LattesAwardItem;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Importa os prêmios de um Currículo Lattes, só por acréscimo
 * (docs/adr/0002-importacao-de-premios-do-lattes.md, RF-13).
 *
 * Usado pelo envio do portal, pelo envio da coordenação em nome do usuário e pela
 * carga inicial dos XMLs guardados. O dono do currículo é sempre o cadastrante.
 *
 * Para cada item válido (nome e ano), na ordem:
 * - item já registrado para o dono (em qualquer situação): "já existente", nada muda;
 * - o dono já é premiado vinculado num prêmio que casa (ano + nome normalizado): "já existente";
 * - casa com exatamente um prêmio: vincula o premiado não vinculado com o nome do dono
 *   ("vinculado") ou acrescenta o dono ("acrescentado");
 * - não casa, ou casa com mais de um: cria um prêmio a revisar ("criado a revisar").
 */
class LattesAwardImporter
{
    public const CREATED_TO_REVIEW = 'created_to_review';
    public const LINKED = 'linked';
    public const ADDED = 'added';
    public const ALREADY_EXISTING = 'already_existing';
    public const IGNORED = 'ignored';

    public const DESCRIPTION_WITHOUT_PROMOTER = 'Prêmio registrado no Currículo Lattes.';

    private const MIN_YEAR = 1900;

    public function __construct(private AwardDuplicateChecker $checker)
    {
    }

    /** Resumo vazio, nas categorias do CA-56. */
    public static function emptySummary(): array
    {
        return [
            self::CREATED_TO_REVIEW => 0,
            self::LINKED => 0,
            self::ADDED => 0,
            self::ALREADY_EXISTING => 0,
            self::IGNORED => 0,
        ];
    }

    /**
     * Lê o XML (ou ZIP) guardado e importa os prêmios dele.
     *
     * @return array{created_to_review: int, linked: int, added: int, already_existing: int, ignored: int}
     * @throws \Throwable arquivo ausente ou inválido; nada é importado
     */
    public function importFromFile(User $owner, string $storagePath): array
    {
        $data = LattesZipXml::extractAwards($storagePath);

        return $this->import($owner, $data['lattes_id'], $data['awards']);
    }

    /**
     * @param list<array{title: string, title_en: string, promoter: string, year: string|int}> $items
     * @return array{created_to_review: int, linked: int, added: int, already_existing: int, ignored: int}
     */
    public function import(User $owner, string $lattesId, array $items): array
    {
        $summary = self::emptySummary();

        DB::transaction(function () use ($owner, $lattesId, $items, &$summary) {
            foreach ($items as $item) {
                $summary[$this->importItem($owner, $lattesId, $item)]++;
            }
        });

        return $summary;
    }

    private function importItem(User $owner, string $lattesId, array $item): string
    {
        $title = trim((string) ($item['title'] ?? '')) !== '' ? $item['title'] : (string) ($item['title_en'] ?? '');
        $title = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $title)), 0, 255);
        $normalized = AwardDuplicateChecker::normalize($title);
        $year = trim((string) ($item['year'] ?? ''));

        if ($normalized === '' || ! ctype_digit($year) || (int) $year < self::MIN_YEAR || (int) $year > (int) date('Y')) {
            return self::IGNORED;
        }
        $year = (int) $year;

        $identity = [
            'user_id' => $owner->id,
            'lattes_id' => $lattesId,
            'year' => $year,
            'title_key' => hash('sha256', $normalized),
        ];

        // Registrado antes (no prêmio, descartado ou recusado): não volta nem muda nada (CA-62, CA-63).
        if (LattesAwardItem::query()->where($identity)->exists()) {
            return self::ALREADY_EXISTING;
        }

        [$award, $outcome] = $this->place($owner, $title, $normalized, $year, trim((string) ($item['promoter'] ?? '')), $lattesId);

        LattesAwardItem::create([
            ...$identity,
            'title' => $title,
            'award_id' => $award->id,
            'status' => LattesAwardItemStatus::IN_AWARD,
        ]);

        return $outcome;
    }

    /** @return array{0: Award, 1: string} o prêmio a que o item levou e o resultado */
    private function place(User $owner, string $title, string $normalized, int $year, string $promoter, string $lattesId): array
    {
        $matches = $this->matching($year, $normalized);

        $alreadyIn = $matches->first(fn (Award $award) => $award->winners->contains('user_id', $owner->id));
        if ($alreadyIn) {
            return [$alreadyIn, self::ALREADY_EXISTING];
        }

        if ($matches->count() === 1) {
            $award = $matches->first();

            return [$award, $this->joinOwner($award, $owner)];
        }

        // Sem casamento, ou casamento ambíguo (CA-60): nenhum prêmio existente é alterado.
        return [$this->createToReview($owner, $title, $year, $promoter, $lattesId), self::CREATED_TO_REVIEW];
    }

    /** @return Collection<int, Award> prêmios (confirmados ou a revisar) do ano com o mesmo nome normalizado */
    private function matching(int $year, string $normalized): Collection
    {
        return Award::with('winners')
            ->where('year', $year)
            ->whereNotNull('title')
            ->orderBy('id')
            ->get()
            ->filter(fn (Award $award) => AwardDuplicateChecker::normalize($award->title) === $normalized)
            ->values();
    }

    /** CA-57 (vincular o premiado com o nome do dono) ou CA-58 (acrescentar o dono). */
    private function joinOwner(Award $award, User $owner): string
    {
        $ownerName = AwardDuplicateChecker::normalize($owner->name);
        $unlinked = $award->winners->first(
            fn ($winner) => $winner->user_id === null && AwardDuplicateChecker::normalize($winner->name) === $ownerName,
        );

        if ($unlinked) {
            $unlinked->update(['user_id' => $owner->id]);
            $outcome = self::LINKED;
        } else {
            $award->winners()->create([
                'user_id' => $owner->id,
                'name' => $owner->name,
                'recipient_type' => $this->recipientTypeOf($owner),
            ]);
            $outcome = self::ADDED;
        }

        // A identidade dos premiados mudou: recalcula a chave e marca possível duplicata (ADR 0001).
        $this->checker->refresh($award);

        if ($award->status === AwardStatus::CONFIRMED) {
            AwardInclusionNotice::firstOrCreate(['user_id' => $owner->id, 'award_id' => $award->id]);
        }

        return $outcome;
    }

    private function createToReview(User $owner, string $title, int $year, string $promoter, string $lattesId): Award
    {
        $award = new Award([
            'user_id' => $owner->id,
            'title' => $title,
            'year' => $year,
            'description' => $promoter !== '' ? "Concedido por {$promoter}." : self::DESCRIPTION_WITHOUT_PROMOTER,
            'source' => AwardSource::LATTES,
            'source_reference' => $lattesId !== '' ? "http://lattes.cnpq.br/{$lattesId}" : null,
        ]);
        // Sem categoria não há chave de duplicata: a checagem acontece na confirmação.
        $award->status = AwardStatus::TO_REVIEW;
        $award->save();

        $award->winners()->create([
            'user_id' => $owner->id,
            'name' => $owner->name,
            'recipient_type' => $this->recipientTypeOf($owner),
        ]);

        return $award;
    }

    private function recipientTypeOf(User $owner): string
    {
        return match ($owner->type) {
            UserType::PROFESSOR => AwardRecipientType::PROFESSOR->value,
            UserType::STUDENT => AwardRecipientType::STUDENT->value,
            default => AwardRecipientType::STAFF->value,
        };
    }
}
