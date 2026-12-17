<?php

namespace App\Services;

use App\Domain\Lattes\LattesZipXml;
use App\Enums\AwardSource;
use App\Enums\AwardStatus;
use App\Enums\LattesAwardItemStatus;
use App\Enums\LattesAwardOutcome;
use App\Models\Award;
use App\Models\AwardInclusionNotice;
use App\Models\LattesAwardItem;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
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
    public const DESCRIPTION_WITHOUT_PROMOTER = 'Prêmio registrado no Currículo Lattes.';

    private const MIN_YEAR = 1900;

    /** Trava que põe as importações em fila: validade e espera máxima, em segundos. */
    private const LOCK_TTL = 120;

    private const LOCK_WAIT = 60;

    public function __construct(private AwardService $awards, private AwardDuplicateChecker $checker)
    {
    }

    /** Resumo vazio, nas categorias do CA-56. */
    public static function emptySummary(): array
    {
        return array_fill_keys(LattesAwardOutcome::values(), 0);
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
        // Uma importação por vez: dois envios simultâneos (orientador e discente) casariam
        // antes de o outro gravar e criariam o mesmo prêmio duas vezes. A trava só é solta
        // depois do commit.
        return Cache::lock('lattes-award-import', self::LOCK_TTL)->block(self::LOCK_WAIT, fn () => DB::transaction(
            function () use ($owner, $lattesId, $items) {
                $summary = self::emptySummary();
                foreach ($items as $item) {
                    $summary[$this->importItem($owner, $lattesId, $item)->value]++;
                }

                return $summary;
            },
        ));
    }

    private function importItem(User $owner, string $lattesId, array $item): LattesAwardOutcome
    {
        $title = trim((string) ($item['title'] ?? '')) !== '' ? $item['title'] : (string) ($item['title_en'] ?? '');
        $title = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $title)), 0, 255);
        $normalized = AwardDuplicateChecker::normalize($title);
        $year = trim((string) ($item['year'] ?? ''));

        if ($normalized === '' || ! ctype_digit($year) || (int) $year < self::MIN_YEAR || (int) $year > (int) date('Y')) {
            return LattesAwardOutcome::IGNORED;
        }
        $year = (int) $year;

        $identity = [
            'user_id' => $owner->id,
            'lattes_id' => $lattesId,
            'year' => $year,
            'title_key' => LattesAwardItem::titleKey($normalized),
        ];

        // Registrado antes (no prêmio, descartado ou recusado): não volta nem muda nada (CA-62, CA-63).
        if (LattesAwardItem::query()->where($identity)->exists()) {
            return LattesAwardOutcome::ALREADY_EXISTING;
        }

        $promoter = trim((string) ($item['promoter'] ?? ''));
        $matches = $this->checker->awardsNamed($year, $normalized, $promoter);

        // O dono saiu de um prêmio com este ano e nome, ou de um dos que casam (renomeado depois).
        if ($this->declinedBy($owner, $year, $identity['title_key'], $matches)) {
            return LattesAwardOutcome::ALREADY_EXISTING;
        }

        [$award, $outcome] = $this->joinOrCreate($owner, $matches, $title, $year, $promoter, $lattesId);

        LattesAwardItem::create([
            ...$identity,
            'title' => $title,
            'award_id' => $award->id,
            'status' => LattesAwardItemStatus::IN_AWARD,
        ]);

        return $outcome;
    }

    /** @param Collection<int, Award> $matches */
    private function declinedBy(User $owner, int $year, string $titleKey, Collection $matches): bool
    {
        return LattesAwardItem::query()
            ->where('user_id', $owner->id)
            ->where('status', LattesAwardItemStatus::DECLINED)
            ->where(fn ($q) => $q
                ->where(fn ($same) => $same->where('year', $year)->where('title_key', $titleKey))
                ->orWhereIn('award_id', $matches->pluck('id')))
            ->exists();
    }

    /**
     * @param Collection<int, Award> $matches
     * @return array{0: Award, 1: LattesAwardOutcome} o prêmio a que o item levou e o resultado
     */
    private function joinOrCreate(User $owner, Collection $matches, string $title, int $year, string $promoter, string $lattesId): array
    {
        $alreadyIn = $matches->first(fn (Award $award) => $award->winners->contains('user_id', $owner->id));
        if ($alreadyIn) {
            return [$alreadyIn, LattesAwardOutcome::ALREADY_EXISTING];
        }

        if ($matches->count() === 1) {
            $award = $matches->first();

            return [$award, $this->joinOwner($award, $owner)];
        }

        // Sem casamento, ou casamento ambíguo (CA-60): nenhum prêmio existente é alterado.
        return [$this->createToReview($owner, $title, $year, $promoter, $lattesId), LattesAwardOutcome::CREATED_TO_REVIEW];
    }

    /** CA-57 (vincular o premiado com o nome do dono) ou CA-58 (acrescentar o dono). */
    private function joinOwner(Award $award, User $owner): LattesAwardOutcome
    {
        $outcome = $this->awards->joinAsWinner($award, $owner)
            ? LattesAwardOutcome::LINKED
            : LattesAwardOutcome::ADDED;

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
            'grantor_id' => $this->awards->findOrCreateGrantor($promoter)?->id,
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
            'recipient_type' => AwardService::recipientTypeOf($owner),
        ]);

        return $award;
    }
}
