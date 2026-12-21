<?php

namespace App\Services;

use App\Enums\UserType;
use App\Models\Course;
use App\Models\Defense;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Grava as defesas raspadas do SIGAA (DefenseScraping) na tabela defenses, que alimenta o
 * gráfico de defesas por ano.
 *
 * Cada defesa vira uma linha por (discente, curso): quem defendeu mestrado e depois doutorado
 * fica com as duas, e a mesma defesa listada duas vezes no SIGAA conta uma vez só.
 * O campo legado users.defended_at guarda só a defesa mais recente, e o cadastro de um discente
 * protegido (is_protected) não é alterado: a defesa dele entra só na tabela defenses.
 */
class SigaaDefenseImporter
{
    public function __construct(private readonly UserService $userService) {}

    /**
     * @param  array<int, array{course_id: ?int, student: string, teacher: string, date: ?string}>  $defenses
     * @return array{recorded: int, protected_kept: array<int, string>}
     */
    public function import(array $defenses): array
    {
        $typeByCourseId = $this->defenseTypeByCourseId();
        $recorded = 0;
        $protectedKept = [];

        foreach ($defenses as $item) {
            if (empty($item['date'])) {
                continue;
            }

            $student = User::where('type', UserType::STUDENT->value)
                ->where('name', $item['student'])
                ->first();

            DB::transaction(function () use ($student, $item, $typeByCourseId, &$protectedKept) {
                if ($student === null) {
                    $student = $this->createDefendedStudent($item);
                    $this->attachAdvisor($student, $item['teacher']);
                } elseif ($student->is_protected) {
                    $protectedKept[] = $student->name;
                } else {
                    $this->markAsDefended($student, $item);
                    $this->attachAdvisor($student, $item['teacher']);
                }

                $this->recordDefense($student, $item, $typeByCourseId->get($item['course_id']));
            });

            $recorded++;
        }

        return ['recorded' => $recorded, 'protected_kept' => array_values(array_unique($protectedKept))];
    }

    /**
     * O SIGAA é a fonte da verdade para as defesas que lista. As linhas migradas de
     * users.defended_at podem ter a data de uma defesa com o curso da outra: a linha na mesma
     * data em outro curso é essa defesa mal arquivada e sai; a do mesmo curso recebe a data do SIGAA.
     */
    private function recordDefense(User $student, array $item, ?string $type): void
    {
        Defense::where('user_id', $student->id)
            ->whereDate('defended_at', $item['date'])
            ->where(fn ($q) => $q->whereNull('course_id')->orWhere('course_id', '!=', $item['course_id']))
            ->delete();

        Defense::updateOrCreate(
            ['user_id' => $student->id, 'course_id' => $item['course_id']],
            ['defended_at' => $item['date'], 'type' => $type],
        );
    }

    private function markAsDefended(User $student, array $item): User
    {
        if (! $this->isMoreRecentThanLegacyDate($student, $item['date'])) {
            return $student;
        }

        $student->defended_at = $item['date'];
        $student->course_id = $item['course_id'] ?? $student->course_id;
        $student->area_id = $student->advisors()->first()?->area_id ?? $student->area_id;
        $student->save();

        return $student;
    }

    private function isMoreRecentThanLegacyDate(User $student, string $date): bool
    {
        return $student->defended_at === null
            || $student->defended_at === User::ESTIMATED_DEFENSE_DATE
            || $date > $student->defended_at;
    }

    private function createDefendedStudent(array $item): User
    {
        $lowestRegistration = User::whereNotNull('registration')
            ->orderBy('registration')
            ->value('registration');

        return $this->userService->createOrUpdateStudent([
            'registration' => $lowestRegistration - 1,
            'name' => $item['student'],
            'course_id' => $item['course_id'],
            'area_id' => $this->findProfessor($item['teacher'])?->area_id,
            'defended_at' => $item['date'],
        ]);
    }

    private function attachAdvisor(User $student, string $teacherName): void
    {
        $teacher = $this->findProfessor($teacherName);

        if ($teacher && $student->advisors()->where('id', $teacher->id)->doesntExist()) {
            $student->advisors()->attach([$teacher->id => ['relation_type' => 'advisor']]);
        }
    }

    private function findProfessor(string $name): ?User
    {
        return User::where('type', UserType::PROFESSOR->value)
            ->where('name', $name)
            ->first(['id', 'area_id']);
    }

    private function defenseTypeByCourseId()
    {
        return Course::pluck('name', 'id')->map(fn (string $name) => match ($name) {
            'Mestrado' => Defense::TYPE_MESTRADO,
            'Doutorado' => Defense::TYPE_DOUTORADO,
            default => null,
        });
    }
}
