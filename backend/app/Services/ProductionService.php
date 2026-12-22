<?php

namespace App\Services;

use App\Services\ProjectService;
use App\Domain\Lattes\LattesZipXml;
use App\Enums\ProductionSource;
use App\Enums\PublisherType;
use App\Models\Production;
use App\Models\Publishers;
use App\Models\User;
use App\Exceptions\UserFacingException;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

class ProductionService
{
    protected $clientHttp;

    public function __construct()
    {
        $this->clientHttp = new Client;
    }

    /**
     * Get production by DOI from Crossref.
     */
    public function createFromDoi(int $userId, string $doi, string $type)
    {
        $url = "https://api.crossref.org/works/doi/{$doi}";

        try {
            $response = $this->clientHttp->get($url, ['query' => []]);
        } catch (ClientException $e) {
            throw new UserFacingException('Não encontramos esse DOI no CrossRef. Confira o DOI e tente de novo.', 422, $e);
        } catch (GuzzleException $e) {
            report($e);

            throw new UserFacingException('Não foi possível consultar o CrossRef agora. Tente de novo mais tarde.', 502, $e);
        }

        if ($response->getStatusCode() !== 200) {
            throw new UserFacingException('Não encontramos esse DOI no CrossRef. Confira o DOI e tente de novo.', 422);
        }

        $data = json_decode($response->getBody(), true);
        $message = $data['message'];
        $productionDoiUrl = 'http://dx.doi.org/'.$message['DOI'];

        $production = Production::where('doi', '=', $productionDoiUrl)->first();
        if ($production) {
            if ($this->checkOwnership($userId, $production->id)) {
                throw new UserFacingException('Esta produção já está cadastrada para este usuário.', 409);
            }
            $production->saveInterTable($userId);
            return [
                'production' => $production,
                'publisher_not_found' => null
            ];
        }

        $title = $message['title'][0];
        if (!empty($message['subtitle'])) {
            $title = $title . ' ' . $message['subtitle'][0];
        }

        $year = $message['published']['date-parts'][0][0];

        $publisher = null;
        $publisherName = '';

        if ($type == 'journal') {
            $publisherName = $message['container-title'][0] ?? '';
            $issns = isset($message['ISSN']) ? (array)$message['ISSN'] : [];

            foreach ($issns as $issn) {
                $cleanIssn = Str::of($issn)->trim()->remove('-')->value();
                $publisher = Publishers::where('name', 'like', "%$publisherName%")
                    ->orWhereHas('issns', function($q) use ($cleanIssn) {
                        $q->where('issn', $cleanIssn);
                    })->first();
                if ($publisher) {
                    break;
                }
            }

            if (!$publisher && $publisherName) {
                $publisher = Publishers::create([
                    'name' => $publisherName,
                    'publisher_type' => PublisherType::JOURNAL->value,
                    'is_approved' => false
                ]);
                foreach ($issns as $issn) {
                    $publisher->issns()->create(['issn' => Str::of($issn)->trim()->remove('-')->value()]);
                }
            }
        } else {
            $publisherName = $message['event']['name'] ?? '';
            $publisher = Publishers::where('name', 'like', "%$publisherName%")->first();

            if (!$publisher && $publisherName) {
                $publisher = Publishers::create([
                    'name' => $publisherName,
                    'publisher_type' => PublisherType::CONFERENCE->value,
                    'is_approved' => false
                ]);
            }
        }

        $productionData = [
            'users_id' => $userId,
            'source' => ProductionSource::DOI->value,
            'title' => $title,
            'year' => $year,
            'publisher_type' => $publisher->publisher_type ?? $type,
            'publisher_id' => $publisher->id ?? null,
            'doi' => $productionDoiUrl
        ];

        $production = Production::create($productionData);
        $production->saveInterTable($userId);

        return [
            'production' => $production,
            'publisher_not_found' => !$publisher ? $publisherName : null
        ];
    }

    /**
    * Import productions from Lattes ZIP file.
    */
    public function importFromLattes(User $user, $filePath)
    {
    $data = LattesZipXml::extractProductions($filePath);
    DB::transaction(function () use ($user, $data) {
        $inLattes = $user->updateLattes($data);
        $this->removeProductionsMissingFromLattes($user, $inLattes);
    });

    // Also import projects from the same file
    app(ProjectService::class)->importFromLattes($user, $filePath);

     return $data;
     }

    /**
     * Get type counts for a specific user (professor).
     */
    public function getTypeCounts(int $userId)
    {
        return Production::ofUser($userId)
            ->selectRaw("SUM(CASE WHEN publisher_type = 'journal' THEN 1 ELSE 0 END) as journal_count")
            ->selectRaw("SUM(CASE WHEN publisher_type = 'conference' THEN 1 ELSE 0 END) as conference_count")
            ->selectRaw("COUNT(*) as total_count")
            ->first();
    }

    /**
     * Store a new production and link to user.
     */
    public function store(array $data, int $userId)
    {
        $production = Production::create($data);
        $production->saveInterTable($userId);
        return $production;
    }

    /**
     * Update a production and set source to MANUAL.
     */
    public function update(Production $production, array $data)
    {
        $production->fill($data);
        $production->markManualEdits();
        $production->save();
        return $production;
    }

    /**
     * Tira da pessoa as produções do Lattes que saíram do currículo.
     * As cadastradas ou ajustadas por ela ficam: só ela decide apagar o próprio trabalho.
     *
     * @param  list<int>  $inLattes
     */
    private function removeProductionsMissingFromLattes(User $user, array $inLattes): void
    {
        $user->writerOf()
            ->whereNotIn('productions.id', $inLattes)
            ->whereNotIn('source', [ProductionSource::MANUAL->value, ProductionSource::DOI->value])
            ->get()
            ->each(fn (Production $production) => $this->removeAuthor($production, $user));
    }

    /** Com outros autores sai só o vínculo; sem outros, a produção é apagada. */
    private function removeAuthor(Production $production, User $user): bool
    {
        if ($production->isWroteBy()->count() > 1) {
            $production->isWroteBy()->detach($user->id);

            return true;
        }

        return (bool) $production->delete();
    }

    /**
     * Delete all productions of a user.
     */
    public function deleteAllUserProductions(User $user)
    {
        $userProductions = $user->writerOf;
        $count = 0;
        foreach ($userProductions as $production) {
            if ($this->removeAuthor($production, $user)) {
                $count++;
            }
        }
        return $count;
    }
    /**
     * Check if a production belongs to a user.
     */
    public function checkOwnership(int $userId, int $productionId): bool
    {
        return Production::where('id', $productionId)
            ->whereHas('isWroteBy', function ($query) use ($userId) {
                $query->where('users.id', $userId);
            })
            ->exists();
    }

    /**
     * Get productions for a specific user with filters and ordering.
     */
    public function getProductionsForUser(int $userId, array $params = [])
    {
        return QueryBuilder::for(Production::ofUser($userId))
            ->addSelect([
                'is_featured' => DB::table('users_productions')
                    ->select('is_featured')
                    ->whereColumn('users_productions.productions_id', 'productions.id')
                    ->where('users_id', $userId)
                    ->limit(1),
            ])
            ->withPublisherAndQualis()
            ->allowedFilters([
                AllowedFilter::partial('title'),
                AllowedFilter::partial('titulo', 'title'), // Alias for frontend
                AllowedFilter::exact('year'),
                AllowedFilter::exact('ano', 'year'), // Alias
                AllowedFilter::exact('publisher_type'),
                AllowedFilter::exact('tipo', 'publisher_type'), // Alias
                AllowedFilter::exact('source'),
                AllowedFilter::exact('origem', 'source'), // Alias
                AllowedFilter::callback('is_featured', function ($query, $value) use ($userId) {
                    if (filter_var($value, FILTER_VALIDATE_BOOLEAN)) {
                        $query->whereExists(function ($subQuery) use ($userId) {
                            $subQuery->select(DB::raw(1))
                                ->from('users_productions')
                                ->whereColumn('users_productions.productions_id', 'productions.id')
                                ->where('users_id', $userId)
                                ->where('is_featured', true);
                        });
                    }
                }),
            ])
            ->allowedSorts(['title', 'year', 'created_at'])
            ->get();
    }

    /**
     * Find a production by ID for a specific user.
     */
    public function findForUser(int $userId, int $productionId): Production
    {
        return Production::ofUser($userId)
            ->where('id', $productionId)
            ->firstOrFail();
    }

    /**
     * Update a production for a specific user.
     */
    public function updateForUser(int $userId, int $productionId, array $data): Production
    {
        $production = $this->findForUser($userId, $productionId);
        return $this->update($production, $data);
    }

    /**
     * Delete a production for a specific user.
     */
    public function deleteForUser(int $userId, int $productionId): bool
    {
        $production = $this->findForUser($userId, $productionId);

        if ($production->isWroteBy()->count() > 1) {
            $production->isWroteBy()->detach($userId);
            return true;
        }

        return $production->delete();
    }
}
