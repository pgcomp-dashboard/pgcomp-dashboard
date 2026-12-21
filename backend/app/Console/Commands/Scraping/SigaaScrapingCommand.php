<?php

namespace App\Console\Commands\Scraping;

use App\Domain\Sigaa\DefenseScraping;
use App\Domain\Sigaa\StudentScraping;
use App\Domain\Sigaa\TeacherScraping;
use App\Enums\UserRelationType;
use App\Enums\UserType;
use App\Exceptions\IsProtectedException;
use App\Models\User;
use App\Services\SigaaDefenseImporter;
use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class SigaaScrapingCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'scraping:sigaa-scraping {programId=1820 : ID do curso no site SIGAA}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'SIGAA Web Scraping';

    /**
     * Execute the console command.
     *
     * @throws Exception
     */
    public function handle(): int
    {
        // @see https://sigaa.ufba.br/sigaa/public/programa/lista.jsf
        $programId = $this->argument('programId');
        if (! is_numeric($programId) || $programId <= 0) {
            $this->error('Informe um ID de curso válido');

            return 1;
        }

        $teacherScraping = new TeacherScraping;
        try {
            $teachers = $teacherScraping->scrapingByProgram((int) $programId);
            Storage::put("teachers-{$programId}.json", json_encode($teachers));
            $this->createOrUpdateTeachers($teachers);

            $teachersWithArea = $teacherScraping->fillProfessorsWithArea();
            $this->info('Professores com área preenchida com sucesso');
            $this->table([
                'Nome',
                'ID Area',
                'Observação',
            ], $teachersWithArea);
        } catch (Exception $e) {
            $this->error($e->getMessage());
        }

        $studentScraping = new StudentScraping;
        try {
            $students = $studentScraping->scrapingByProgram((int) $programId);
            Storage::put("students-{$programId}.json", json_encode($students));
            $this->createOrUpdateStudents($students);
        } catch (Exception $e) {
            $this->error($e->getMessage());
        }

        $defenseScraping = new DefenseScraping;
        try {
            $data = $defenseScraping->scrapingByProgram((int) $programId);
            Storage::put("defenses-{$programId}.json", json_encode($data));
            $this->updateDefended($data);
        } catch (Exception $e) {
            $this->error($e->getMessage());
        }

        return 0;
    }

    private function createOrUpdateTeachers(array $teachers): void
    {
        $service = app(\App\Services\UserService::class);

        foreach ($teachers as $teacher) {
            try {
                $user = $service->createOrUpdateTeacherByScraping($teacher);
                $this->info("Docente {$user->name} cadastrado/atualizado com sucesso");
            } catch (IsProtectedException $exception) {
                $msg = "Erro ao cadastrar/atualizar docente {$teacher['name']}: {$exception->getMessage()}";
                $this->error($msg);
                Log::error($msg, $teacher);
            } catch (ValidationException $exception) {
                $msg = "Erro ao cadastrar/atualizar docente {$teacher['name']}: {$exception->getMessage()}";
                $this->error($msg);
                Log::error($msg, $teacher);
            }
        }
    }

    private function createOrUpdateStudents(array $students): void
    {
        $service = app(\App\Services\UserService::class);

        foreach ($students as $student) {
            try {
                $user = DB::transaction(function () use ($student, $service) {
                    $user = $service->createOrUpdateStudent($student);
                    $allTeachers = $this->getAdvisorIds($student['teachers']);

                    $advisors = Arr::where($allTeachers, function ($i) {
                        return $i['relation_type'] === UserRelationType::ADVISOR->value;
                    });
                    $service->syncAdvisors($user, $advisors);
                    $advisor = $user->advisors()->first();
                    if ($advisor) {
                        $user->area_id = $advisor->area_id;
                        $user->save();
                    }

                    $coAdvisors = Arr::where($allTeachers, function ($i) {
                        return $i['relation_type'] === UserRelationType::CO_ADVISOR->value;
                    });
                    $user->coadvisors()->sync($coAdvisors);

                    return $user;
                });

                $this->info("Discente {$user->name} cadastrado/atualizado com sucesso");
            } catch (IsProtectedException $exception) {
                $msg = "Erro ao cadastrar/atualizar docente {$student['name']}: {$exception->getMessage()}";
                $this->error($msg);
                Log::error($msg, $student);
            } catch (ValidationException $exception) {
                $msg = "Erro ao cadastrar/atualizar discente {$student['name']}: {$exception->getMessage()}";
                $this->error($msg);
                Log::error($msg, $student);
            }
        }
    }

    private function getAdvisorIds(array $teachers): array
    {
        $service = app(\App\Services\UserService::class);
        $advisorIds = [];

        foreach ($teachers as $teacher) {
            if (empty($teacher['siape'])) {
                continue;
            }
            $teacherModel = User::where('siape', $teacher['siape'])->first();
            if (empty($teacherModel)) {
                $this->warn(
                    "Docente {$teacher['name']} ({$teacher['relation_type']} - {$teacher['siape']}) não encontrado!"
                );
                $teacherModel = $service->createOrUpdateTeacherByScraping($teacher);
            }
            $advisorIds[$teacherModel->id] = ['relation_type' => $teacher['relation_type']];
        }

        return $advisorIds;
    }

    private function updateDefended(array $data): void
    {
        $result = app(SigaaDefenseImporter::class)->import($data);

        foreach ($result['protected_kept'] as $name) {
            $this->warn("{$name} | discente protegido: cadastro mantido, defesa registrada.");
        }

        $this->info("{$result['recorded']} defesa(s) registrada(s).");
    }
}
