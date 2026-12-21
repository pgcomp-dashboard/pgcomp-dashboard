<?php

namespace App\Services;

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
    private const CATEGORY = 'Palestra em evento internacional';

    /** @return array{created: int, already_existing: int} */
    public function importFromFile(User $owner, string $storagePath): array
    {
        $talks = LattesZipXml::extractInternationalTalks($storagePath);
        $summary = ['created' => 0, 'already_existing' => 0];
        if ($talks === []) {
            return $summary;
        }

        $category = InternationalizationCategory::firstOrCreate(['name' => self::CATEGORY]);
        $isProfessor = $owner->type === UserType::PROFESSOR || ($owner->type !== UserType::STUDENT && $owner->siape);
        $course = $isProfessor ? InternationalizationCourse::PROFESSOR : match ($owner->course?->name) {
            'Mestrado' => InternationalizationCourse::MASTERS,
            'Doutorado' => InternationalizationCourse::DOCTORATE,
            default => InternationalizationCourse::NOT_INFORMED,
        };

        $profile = [
            'category_id' => $category->id,
            'full_name' => $owner->name,
            'registration_number' => (string) ($isProfessor ? $owner->siape : $owner->registration),
            'level' => $isProfessor ? InternationalizationLevel::PROFESSOR : InternationalizationLevel::STUDENT,
            'course' => $course,
            'lattes_status' => InternationalizationLattesStatus::REGISTERED,
        ];

        return DB::transaction(function () use ($owner, $talks, $profile, $summary) {
            User::query()->whereKey($owner->id)->lockForUpdate()->firstOrFail();

            foreach ($talks as $talk) {
                $key = hash('sha256', json_encode([
                    $talk['year'],
                    Str::lower(Str::ascii($talk['title'])),
                    Str::lower(Str::ascii($talk['event'])),
                ], JSON_THROW_ON_ERROR));
                $url = $talk['url'];
                $hasUrl = strlen($url) <= 2048 && preg_match('~^https?://~i', $url) && filter_var($url, FILTER_VALIDATE_URL);
                $description = implode(' · ', array_filter([$talk['title'], $talk['event'], $talk['city']]));

                $action = InternationalizationAction::firstOrCreate([
                    'user_id' => $owner->id,
                    'lattes_import_key' => $key,
                ], $profile + [
                    'country' => mb_substr($talk['country'], 0, 255) ?: null,
                    'institution' => mb_substr($talk['institution'], 0, 255) ?: null,
                    'description' => mb_substr($description, 0, 5000),
                    'period_year' => $talk['year'],
                    // Limites usados na ordenação e nos filtros existentes. A API expõe só o ano.
                    'start_date' => $talk['year'].'-01-01',
                    'end_date' => $talk['year'].'-12-31',
                    'url' => $hasUrl ? $url : null,
                ]);

                $summary[$action->wasRecentlyCreated ? 'created' : 'already_existing']++;
            }

            return $summary;
        }, 3);
    }
}
