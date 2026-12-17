<?php

namespace App\Services;

use App\Enums\AwardRecipientType;
use App\Enums\AwardSource;
use App\Enums\AwardStatus;
use App\Enums\LattesAwardItemStatus;
use App\Enums\UserType;
use App\Exceptions\AwardDuplicate;
use App\Models\Award;
use App\Models\AwardCategory;
use App\Models\AwardGrantingType;
use App\Models\AwardGrantor;
use App\Models\AwardWinner;
use App\Models\LattesAwardItem;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class AwardService
{
    private const ATTACHMENTS_DIR = 'award-attachments';

    public function __construct(private AwardDuplicateChecker $checker)
    {
    }

    /** @throws AwardDuplicate */
    public function create(array $data, int $userId, ?UploadedFile $attachment, bool $confirmSimilar = false): Award
    {
        $winners = $this->linkedWinnersFromAccounts($data['winners']);
        unset($data['winners'], $data['confirm_similar']);

        $data['user_id'] = $userId;
        $data['award_category_id'] = (int) $data['award_category_id'];
        $data['year'] = (int) $data['year'];
        $data['source'] = AwardSource::MANUAL;

        $key = $this->assertAccepted($data, $winners, null, $confirmSimilar);

        if ($attachment) {
            $data['attachment_path'] = $attachment->store(self::ATTACHMENTS_DIR);
            $data['attachment_name'] = $attachment->getClientOriginalName();
        }

        try {
            return DB::transaction(function () use ($data, $winners, $key) {
                $award = new Award($data);
                $award->duplicate_key = $key;
                $award->save();
                $award->winners()->createMany($winners);

                return $award->load('category', 'user', 'winners');
            });
        } catch (QueryException $e) {
            if (isset($data['attachment_path'])) {
                Storage::delete($data['attachment_path']);
            }
            throw $this->translateDuplicateKeyViolation($e, $key);
        }
    }

    /** @throws AwardDuplicate */
    public function update(
        Award $award,
        array $data,
        ?UploadedFile $attachment,
        bool $removeAttachment,
        bool $confirmSimilar = false,
    ): Award {
        $winners = $this->linkedWinnersFromAccounts($data['winners']);
        unset($data['winners'], $data['confirm_similar']);
        $data['award_category_id'] = (int) $data['award_category_id'];
        $data['year'] = (int) $data['year'];
        // Cliente que não envia o concedente não o apaga, e a chave considera o que fica gravado.
        $data += ['grantor_id' => $award->grantor_id];

        // Prêmio marcado como possível duplicata, editado sem mexer em categoria, ano, nome, concedente ou
        // premiados: a coincidência continua, então não há o que recusar e a marca fica.
        $keepsMark = $award->possible_duplicate_of !== null
            && $this->checker->keyFor($data['award_category_id'], $data['year'], $data['title'] ?? null, $data['grantor_id'], $this->checker->identitiesOf($winners))
                === $this->checker->keyFor($award->award_category_id, $award->year, $award->title, $award->grantor_id, $this->checker->identitiesOf($award->winners));

        $key = $keepsMark ? null : $this->assertAccepted($data, $winners, $award->id, $confirmSimilar);

        $oldAttachment = $award->attachment_path;
        if ($attachment) {
            $data['attachment_path'] = $attachment->store(self::ATTACHMENTS_DIR);
            $data['attachment_name'] = $attachment->getClientOriginalName();
        } elseif ($removeAttachment) {
            $data['attachment_path'] = null;
            $data['attachment_name'] = null;
        }

        try {
            $award = DB::transaction(function () use ($award, $data, $winners, $key, $keepsMark) {
                $award->fill($data);
                // Editar um prêmio a revisar é confirmá-lo; um confirmado nunca volta a revisar (CA-73, CA-78).
                $award->status = AwardStatus::CONFIRMED;
                $award->duplicate_key = $key;
                if (! $keepsMark) {
                    $award->possible_duplicate_of = null;
                }
                $award->save();
                $award->winners()->delete();
                $award->winners()->createMany($winners);

                // A edição pode ter desfeito a coincidência com prêmios marcados como duplicata deste.
                $this->checker->refreshDependentsOf($award->id);

                return $award->load('category', 'grantingType', 'grantor', 'user', 'winners');
            });
        } catch (QueryException $e) {
            if ($attachment) {
                Storage::delete($data['attachment_path']);
            }
            throw $this->translateDuplicateKeyViolation($e, $key);
        }

        // O arquivo antigo só sai depois que a edição foi gravada.
        if (($attachment || $removeAttachment) && $oldAttachment) {
            Storage::delete($oldAttachment);
        }

        return $award;
    }

    public function delete(Award $award): void
    {
        DB::transaction(function () use ($award) {
            $dependents = Award::where('possible_duplicate_of', $award->id)->pluck('id');
            $award->delete();
            $this->checker->refreshMany($dependents);
        });

        // O arquivo só sai depois que o registro saiu de fato.
        $this->deleteAttachment($award);
    }

    /**
     * O premiado deixa de ser vinculado; o nome continua no prêmio e a chave é recalculada.
     * O item do Lattes que o levou ao prêmio passa a recusado e não o recoloca nele (CA-82).
     * A recusa é registrada mesmo sem item anterior (quem entrou por cadastro ou reivindicação),
     * para um envio posterior do Lattes também não o recolocar (CA-63).
     */
    public function leave(Award $award, User $user): void
    {
        DB::transaction(function () use ($award, $user) {
            $award->winners()->where('user_id', $user->id)->update(['user_id' => null]);
            LattesAwardItem::query()
                ->where('user_id', $user->id)
                ->where('award_id', $award->id)
                ->update(['status' => LattesAwardItemStatus::DECLINED]);

            if (AwardDuplicateChecker::normalize($award->title) !== '') {
                // Com o concedente, para a recusa não valer para o prêmio de mesmo nome de outro evento.
                $title = $award->fullName();
                // Sem currículo (lattes_id vazio): a recusa vale para qualquer envio da pessoa.
                LattesAwardItem::updateOrCreate(
                    ['user_id' => $user->id, 'lattes_id' => '', 'year' => $award->year, 'title_key' => LattesAwardItem::titleKey(AwardDuplicateChecker::normalize($title))],
                    ['title' => mb_substr($title, 0, 255), 'award_id' => $award->id, 'status' => LattesAwardItemStatus::DECLINED],
                );
            }

            $this->checker->refresh($award);
        });
    }

    /**
     * Põe o usuário entre os premiados vinculados: vincula o premiado não vinculado com o
     * nome normalizado dele, se houver, ou o acrescenta com o tipo da conta (CA-57, CA-58, CA-84).
     * Recalcula a chave, o que marca possível duplicata se o prêmio ficar idêntico a outro.
     *
     * @return bool true se vinculou um premiado existente, false se acrescentou
     */
    public function joinAsWinner(Award $award, User $user): bool
    {
        $name = AwardDuplicateChecker::normalize($user->name);
        $unlinked = $award->winners()->whereNull('user_id')->get()
            ->first(fn (AwardWinner $winner) => AwardDuplicateChecker::normalize($winner->name) === $name);

        if ($unlinked) {
            $unlinked->update(['user_id' => $user->id]);
        } else {
            $award->winners()->create([
                'user_id' => $user->id,
                'name' => $user->name,
                'recipient_type' => self::recipientTypeOf($user),
            ]);
        }

        $this->checker->refresh($award);

        return $unlinked !== null;
    }

    public static function recipientTypeOf(User $user): string
    {
        return match ($user->type) {
            UserType::PROFESSOR => AwardRecipientType::PROFESSOR->value,
            UserType::STUDENT => AwardRecipientType::STUDENT->value,
            default => AwardRecipientType::STAFF->value,
        };
    }

    /**
     * Devolve a categoria com nome equivalente (sem diferenciar maiúsculas, acentos ou
     * espaços) ou cria uma nova. O segundo valor diz se foi criada.
     *
     * @return array{0: AwardCategory, 1: bool}
     */
    public function findOrCreateCategory(string $name): array
    {
        $category = $this->findOrCreateNamed(AwardCategory::class, $name);

        return [$category, $category->wasRecentlyCreated];
    }

    /** Concedente com nome equivalente, ou um novo; null se o nome vier vazio. */
    public function findOrCreateGrantor(?string $name): ?AwardGrantor
    {
        return AwardDuplicateChecker::normalize($name) === '' ? null : $this->findOrCreateNamed(AwardGrantor::class, $name);
    }

    /**
     * @template T of AwardCategory|AwardGrantor
     * @param class-string<T> $model
     * @return T
     */
    private function findOrCreateNamed(string $model, string $name): AwardCategory|AwardGrantor
    {
        $normalized = AwardDuplicateChecker::normalize($name);
        $existing = $model::query()->orderBy('id')->get()
            ->first(fn ($option) => AwardDuplicateChecker::normalize($option->name) === $normalized);

        // createOrFirst: se outra pessoa criar o mesmo nome ao mesmo tempo, devolve o dela.
        return $existing ?? $model::createOrFirst([
            'name' => mb_substr(trim((string) preg_replace('/\s+/u', ' ', $name)), 0, 255),
        ]);
    }

    /**
     * Docentes e discentes que podem ser escolhidos como premiados, só com id, nome e tipo.
     * "related" marca orientador e coorientador (para discentes) ou orientandos e
     * coorientandos (para docentes), que o formulário mostra primeiro.
     *
     * @return \Illuminate\Support\Collection<int, User>
     */
    public function people(User $user)
    {
        $relatedIds = DB::table('user_user')
            ->where('student_user_id', $user->id)->pluck('professor_user_id')
            ->merge(DB::table('user_user')->where('professor_user_id', $user->id)->pluck('student_user_id'))
            ->map(fn ($id) => (int) $id)
            ->flip();

        return User::query()
            ->whereIn('type', ['professor', 'student'])
            ->orderBy('name')
            ->get(['id', 'name', 'type'])
            ->each(fn (User $person) => $person->setAttribute('related', $relatedIds->has($person->id)));
    }

    /**
     * Prêmios com premiado não vinculado cujo nome normalizado é igual ao do usuário,
     * exceto aqueles em que ele já é premiado vinculado. O tipo não é comparado.
     *
     * @return \Illuminate\Support\Collection<int, Award> cada um com claimable_winner_id
     */
    public function claimableBy(User $user)
    {
        $name = AwardDuplicateChecker::normalize($user->name);
        $tokens = explode(' ', $name);
        $longest = collect($tokens)->sortByDesc(fn ($t) => strlen($t))->first() ?? '';

        // Pré-filtro no banco (a colação já ignora maiúsculas e acentos); a comparação exata é feita aqui.
        $candidates = AwardWinner::query()
            ->whereNull('user_id')
            ->where('name', 'like', '%' . addcslashes($longest, '%_\\') . '%')
            ->whereDoesntHave('award.winners', fn ($q) => $q->where('user_id', $user->id))
            ->orderBy('id')
            ->get()
            ->filter(fn (AwardWinner $w) => AwardDuplicateChecker::normalize($w->name) === $name)
            ->unique('award_id');

        $awards = Award::with('category', 'user', 'winners')
            ->whereKey($candidates->pluck('award_id'))
            ->orderByDesc('year')
            ->orderByDesc('id')
            ->get();

        $winnerByAward = $candidates->pluck('id', 'award_id');

        return $awards->each(fn (Award $award) => $award->setAttribute('claimable_winner_id', $winnerByAward[$award->id]));
    }

    /** Vincula o usuário a um premiado não vinculado com o mesmo nome dele. */
    public function claim(Award $award, AwardWinner $winner, User $user): Award
    {
        if ($winner->user_id !== null) {
            throw ValidationException::withMessages(['winner' => 'Este premiado já está vinculado a uma conta.']);
        }

        if ($award->hasLinkedWinner($user)) {
            throw ValidationException::withMessages(['winner' => 'Você já é premiado neste prêmio.']);
        }

        if (AwardDuplicateChecker::normalize($winner->name) !== AwardDuplicateChecker::normalize($user->name)) {
            throw ValidationException::withMessages([
                'winner' => 'O nome do premiado não é igual ao seu. Peça a um envolvido para corrigir o prêmio.',
            ]);
        }

        DB::transaction(function () use ($award, $winner, $user) {
            $winner->update(['user_id' => $user->id]);
            $this->checker->refresh($award);
        });

        return $award->fresh()->load('category', 'user', 'winners');
    }

    /**
     * Importação em lote (origem "planilha", ou "redes sociais" quando a linha informar). Linhas com nome do prêmio que forem
     * duplicata de um prêmio existente, ou de uma linha anterior do lote, são puladas
     * e listadas em skipped_duplicates. Linhas sem nome entram como antes.
     */
    public function import(array $records, int $ownerId): array
    {
        $categoryIds = AwardCategory::query()
            ->whereIn('name', array_unique(array_column($records, 'award_category_name')))
            ->pluck('id', 'name');
        $grantingTypeIds = AwardGrantingType::pluck('id', 'name')
            ->mapWithKeys(fn (int $id, string $name) => [AwardDuplicateChecker::normalize($name) => $id]);

        $allWinners = [];
        foreach ($records as $awardIndex => $record) {
            foreach ($record['winners'] as $winner) {
                $allWinners[] = [
                    ...$winner,
                    'award_index' => $awardIndex + 1,
                ];
            }
        }

        $resolvedWinners = $this->resolveWinnerUsers($allWinners);
        $importedAwards = 0;
        $linkedWinners = 0;
        $unlinkedWinners = [];
        $skippedDuplicates = [];

        DB::transaction(function () use (
            $records,
            $ownerId,
            $categoryIds,
            $grantingTypeIds,
            $resolvedWinners,
            &$importedAwards,
            &$linkedWinners,
            &$unlinkedWinners,
            &$skippedDuplicates,
        ) {
            $winnerOffset = 0;
            foreach ($records as $index => $record) {
                $winners = array_slice($resolvedWinners, $winnerOffset, count($record['winners']));
                $winnerOffset += count($record['winners']);

                $categoryId = (int) $categoryIds[$record['award_category_name']];
                $grantorId = $this->findOrCreateGrantor($record['granted_by'] ?? null)?->id;
                $key = $this->checker->keyFor(
                    $categoryId,
                    (int) $record['year'],
                    $record['title'] ?? null,
                    $grantorId,
                    $this->checker->identitiesOf($winners),
                );

                if ($key !== null && ($existingId = $this->checker->awardIdWithKey($key))) {
                    $skippedDuplicates[] = ['award_index' => $index + 1, 'duplicate_of' => $existingId];

                    continue;
                }

                $award = new Award([
                    'user_id' => $ownerId,
                    'title' => $record['title'] ?? null,
                    'granting_type_id' => $grantingTypeIds[AwardDuplicateChecker::normalize($record['granting_type_name'] ?? null)] ?? null,
                    'grantor_id' => $grantorId,
                    'year' => $record['year'],
                    'scope' => $record['scope'],
                    'award_category_id' => $categoryId,
                    'description' => $record['description'],
                    'url' => $record['url'] ?? null,
                    'source' => $record['source'] ?? AwardSource::SPREADSHEET,
                    'source_reference' => $record['post_url'] ?? null,
                ]);
                $award->duplicate_key = $key;
                $award->save();

                $award->winners()->createMany(array_map(function (array $winner) {
                    unset($winner['award_index']);

                    return $winner;
                }, $winners));
                $importedAwards++;

                foreach ($winners as $winner) {
                    if ($winner['user_id'] !== null) {
                        $linkedWinners++;
                    } else {
                        $unlinkedWinners[] = [
                            'award_index' => $winner['award_index'],
                            'name' => $winner['name'],
                            'recipient_type' => $winner['recipient_type'],
                        ];
                    }
                }
            }
        });

        return [
            'imported_count' => $importedAwards,
            'linked_winners_count' => $linkedWinners,
            'unlinked_winners' => $unlinkedWinners,
            'skipped_duplicates' => $skippedDuplicates,
        ];
    }

    public function download(Award $award)
    {
        if (! $award->attachment_path || ! Storage::exists($award->attachment_path)) {
            return response()->json(['message' => 'Arquivo não encontrado'], 404);
        }

        return Storage::download($award->attachment_path, $award->attachment_name);
    }

    /** Verifica duplicata e duplicata parcial; devolve a chave a gravar. */
    private function assertAccepted(array $data, array $winners, ?int $exceptAwardId, bool $confirmSimilar): ?string
    {
        $identities = $this->checker->identitiesOf($winners);
        $key = $this->checker->keyFor($data['award_category_id'], $data['year'], $data['title'] ?? null, $data['grantor_id'] ?? null, $identities);

        $this->checker->assertAccepted(
            $data['award_category_id'],
            $data['year'],
            $key,
            $identities,
            $exceptAwardId,
            $confirmSimilar,
        );

        return $key;
    }

    /** Dois cadastros iguais ao mesmo tempo: o índice único barra o segundo, que recebe o mesmo 409. */
    private function translateDuplicateKeyViolation(QueryException $e, ?string $key): \Throwable
    {
        if ($key === null || ! AwardDuplicateChecker::isDuplicateKeyViolation($e)) {
            return $e;
        }

        return AwardDuplicate::exact((int) $this->checker->awardIdWithKey($key));
    }

    /**
     * Premiado vinculado leva o nome da conta escolhida; o não vinculado fica só com nome e tipo.
     * No cadastro manual o vínculo vem da conta escolhida, nunca de adivinhar pelo nome.
     */
    private function linkedWinnersFromAccounts(array $winners): array
    {
        $userIds = array_filter(array_map(fn (array $w) => $w['user_id'] ?? null, $winners));
        $accounts = $userIds === [] ? collect() : User::query()->whereKey($userIds)->get(['id', 'name', 'type'])->keyBy('id');

        // Premiado vinculado: nome e tipo vêm da conta, não do que o cliente mandou.
        return array_map(function (array $winner) use ($accounts) {
            $userId = isset($winner['user_id']) ? (int) $winner['user_id'] : null;
            $account = $userId ? $accounts[$userId] : null;

            return [
                'user_id' => $userId,
                'name' => $account ? $account->name : trim($winner['name']),
                'recipient_type' => $account ? $account->type->value : $winner['recipient_type'],
            ];
        }, $winners);
    }

    private function deleteAttachment(Award $award): void
    {
        if ($award->attachment_path) {
            Storage::delete($award->attachment_path);
        }
    }

    private function resolveWinnerUsers(array $winners): array
    {
        $names = array_values(array_unique(array_map(
            fn (array $winner) => mb_strtolower(trim($winner['name'])),
            $winners,
        )));
        $usersByNameAndType = [];

        if ($names !== []) {
            User::query()
                ->whereIn('type', ['professor', 'student'])
                ->whereIn(DB::raw('LOWER(TRIM(name))'), $names)
                ->get(['id', 'name', 'type'])
                ->each(function (User $user) use (&$usersByNameAndType) {
                    $key = $user->type->value . "\0" . mb_strtolower(trim($user->name));
                    $usersByNameAndType[$key][] = $user->id;
                });
        }

        return array_map(function (array $winner) use ($usersByNameAndType) {
            $userType = $winner['recipient_type'];
            $key = $userType . "\0" . mb_strtolower(trim($winner['name']));
            $matches = $usersByNameAndType[$key] ?? [];

            $winner['user_id'] = count($matches) === 1 ? $matches[0] : null;
            return $winner;
        }, $winners);
    }
}
