<?php

namespace App\Domain\Alumni;

use App\Enums\UserType;
use App\Models\Defense;
use App\Models\User;

/**
 * O que o portal já sabe sobre quem está logado, no formato das respostas do formulário de
 * egressos. Só entram valores que o formulário aceita; o resto a pessoa responde.
 */
class AlumniPrefill
{
    private const UFBA = '/@([a-z0-9-]+\.)*ufba\.br$/i';

    public static function for(User $user): array
    {
        $user->loadMissing('secondaryEmail', 'course', 'area', 'advisors', 'defenses');

        // O portal guarda dois e-mails sem dizer qual é o da UFBA: decide pelo domínio.
        $emails = collect([$user->email, $user->secondaryEmail?->email])->filter()->values();
        $ufba = $emails->first(fn ($email) => preg_match(self::UFBA, $email));
        $answers = [
            'full_name' => $user->name,
            'ufba_email' => $ufba,
            'alternative_email' => $emails->first(fn ($email) => $email !== $ufba),
        ];

        if ($user->type === UserType::STUDENT) {
            $course = mb_strtolower((string) $user->course?->name);
            $areas = collect(self::options('area'));
            $answers += [
                'advisor_name' => $user->advisors->first()?->name,
                'course' => match (true) {
                    str_contains($course, 'doutorado') => 'Doutorado',
                    str_contains($course, 'mestrado') => 'Mestrado',
                    default => null,
                },
                'start_year' => $user->ano_ingresso,
                'end_year' => self::defenseYear($user),
                'area' => $areas->first(fn ($option) => mb_strtolower($option) === mb_strtolower((string) $user->area?->area)),
            ];
        }

        return array_filter($answers, fn ($value) => $value !== null && $value !== '');
    }

    /** Ano da defesa mais recente registrada (a data estimada do cadastro não conta). */
    private static function defenseYear(User $user): ?int
    {
        $dates = $user->defenses
            ->map(fn (Defense $defense) => $defense->defended_at?->toDateString())
            ->push($user->defended_at ? substr((string) $user->defended_at, 0, 10) : null)
            ->filter(fn ($date) => $date && $date !== User::ESTIMATED_DEFENSE_DATE && $date <= now()->toDateString());

        return $dates->isEmpty() ? null : (int) substr($dates->max(), 0, 4);
    }

    private static function options(string $key): array
    {
        return collect(AlumniSurveyForm::fields())->firstWhere('key', $key)['options'] ?? [];
    }
}
