<?php

namespace App\Services;

use App\Domain\Lattes\InternationalReviewActivities;
use App\Domain\Lattes\LattesZipXml;
use App\Enums\InternationalizationCourse;
use App\Enums\InternationalizationLattesStatus;
use App\Enums\InternationalizationLevel;
use App\Enums\UserType;
use App\Models\InternationalizationAction;
use App\Models\InternationalizationCategory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LattesInternationalizationImporter
{
    private const REVIEW_CATEGORIES = [
        'conference' => 'Revisão de conferência internacional',
        'journal' => 'Revisão de periódico internacional',
    ];

    /** @return array{talks: array{created: int, already_existing: int}, reviews: array{created: int, already_existing: int}} */
    public function importFromFile(User $owner, string $storagePath): array
    {
        ['talks' => $talks, 'reviews' => $reviews] = LattesZipXml::extractInternationalization($storagePath);
        $emptyCounts = ['created' => 0, 'already_existing' => 0];
        $summary = ['talks' => $emptyCounts, 'reviews' => $emptyCounts];
        if ($talks === [] && $reviews === []) {
            return $summary;
        }

        $talkCategoryId = $talks === [] ? null : InternationalizationCategory::firstOrCreate(['name' => 'Palestra em evento internacional'])->id;
        $reviewCategoryIds = [];
        foreach (array_unique(array_column($reviews, 'type')) as $type) {
            $reviewCategoryIds[$type] = InternationalizationCategory::firstOrCreate(['name' => self::REVIEW_CATEGORIES[$type]])->id;
        }

        $isProfessor = $owner->type === UserType::PROFESSOR || ($owner->type !== UserType::STUDENT && $owner->siape);
        $course = $isProfessor ? InternationalizationCourse::PROFESSOR : match ($owner->course?->name) {
            'Mestrado' => InternationalizationCourse::MASTERS,
            'Doutorado' => InternationalizationCourse::DOCTORATE,
            default => InternationalizationCourse::NOT_INFORMED,
        };

        $profile = [
            'full_name' => $owner->name,
            'registration_number' => (string) ($isProfessor ? $owner->siape : $owner->registration),
            'level' => $isProfessor ? InternationalizationLevel::PROFESSOR : InternationalizationLevel::STUDENT,
            'course' => $course,
            'lattes_status' => InternationalizationLattesStatus::REGISTERED,
        ];

        return DB::transaction(function () use ($owner, $talks, $reviews, $profile, $summary, $talkCategoryId, $reviewCategoryIds) {
            User::query()->whereKey($owner->id)->lockForUpdate()->firstOrFail();

            foreach ($talks as $talk) {
                $identity = [
                    $talk['year'],
                    Str::lower(Str::ascii($talk['title'])),
                    Str::lower(Str::ascii($talk['event'])),
                ];
                $url = $talk['url'];
                $hasUrl = strlen($url) <= 2048 && preg_match('~^https?://~i', $url) && filter_var($url, FILTER_VALIDATE_URL);
                $description = implode(' · ', array_filter([$talk['title'], $talk['event'], $talk['city']]));

                $result = $this->store($owner, $identity, $talk['year'], $profile + [
                    'category_id' => $talkCategoryId,
                    'country' => mb_substr($talk['country'], 0, 255) ?: null,
                    'institution' => mb_substr($talk['institution'], 0, 255) ?: null,
                    'description' => $description,
                    'url' => $hasUrl ? $url : null,
                ]);
                $summary['talks'][$result]++;
            }

            foreach ($reviews as $review) {
                $identity = ['review', $review['type'], $review['year'], InternationalReviewActivities::normalize($review['venue'])];
                $description = implode(' · ', array_filter([$review['venue'], $review['role'], $review['period']]));
                $result = $this->store($owner, $identity, $review['year'], $profile + [
                    'category_id' => $reviewCategoryIds[$review['type']],
                    'country' => mb_substr($review['country'], 0, 255) ?: null,
                    'institution' => mb_substr($review['venue'], 0, 255),
                    'description' => $description,
                ]);
                $summary['reviews'][$result]++;
            }

            return $summary;
        }, 3);
    }

    /** @return 'created'|'already_existing' */
    private function store(User $owner, array $identity, int $year, array $data): string
    {
        $data['description'] = mb_substr($data['description'], 0, 5000);
        $action = InternationalizationAction::firstOrCreate([
            'user_id' => $owner->id,
            'lattes_import_key' => hash('sha256', json_encode($identity, JSON_THROW_ON_ERROR)),
        ], $data + [
            'period_year' => $year,
            // Limites usados na ordenação e nos filtros existentes. A API expõe só o ano.
            'start_date' => $year.'-01-01',
            'end_date' => $year.'-12-31',
        ]);

        return $action->wasRecentlyCreated ? 'created' : 'already_existing';
    }
}
