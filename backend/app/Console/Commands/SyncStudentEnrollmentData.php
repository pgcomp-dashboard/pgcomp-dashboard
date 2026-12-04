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
                        $student->enrollment_year = User::extractEnrollmentYear($student->registration);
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

}
