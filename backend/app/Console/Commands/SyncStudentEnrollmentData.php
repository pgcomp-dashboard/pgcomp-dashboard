<?php

namespace App\Console\Commands;

use App\Enums\UserType;
use App\Models\User;
use Illuminate\Console\Command;

class SyncStudentEnrollmentData extends Command
{
    protected $signature = 'students:sync-enrollment-data';

    protected $description = 'Preenche o ano de ingresso dos discentes a partir da matrícula';

    public function handle(): int
    {
        $updated = 0;
        $unrecognized = 0;

        User::query()
            ->where('type', UserType::STUDENT->value)
            ->orderBy('id')
            ->chunkById(200, function ($students) use (&$updated, &$unrecognized) {
                foreach ($students as $student) {
                    if ($student->enrollment_year === null) {
                        $student->enrollment_year = $this->yearFromRegistration($student->registration);
                    }

                    if ($student->enrollment_year === null) {
                        $unrecognized++;
                    }

                    if ($student->isDirty()) {
                        $student->save();
                        $updated++;
                    }
                }
            });

        $this->info("Discentes atualizados: {$updated}");
        if ($unrecognized > 0) {
            $this->warn("Matrículas sem formato reconhecido e sem ano informado: {$unrecognized}");
        }

        return self::SUCCESS;
    }

    private function yearFromRegistration(int|string|null $registration): ?int
    {
        $registration = (string) $registration;

        if (preg_match('/^20\d{2}/', $registration) === 1) {
            return (int) substr($registration, 0, 4);
        }

        if (preg_match('/^([12])(\d{2})/', $registration, $matches) === 1) {
            $century = $matches[1] === '1' ? 1900 : 2000;

            return $century + (int) $matches[2];
        }

        return null;
    }
}
