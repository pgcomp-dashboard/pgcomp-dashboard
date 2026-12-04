<?php

namespace Tests\Unit;

use App\Enums\StudentDefenseStatus;
use App\Enums\UserType;
use App\Models\Course;
use App\Models\Defense;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

class StudentDefenseStatusTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-03');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_stored_enrollment_year_is_on_time_before_the_deadline_year(): void
    {
        $student = $this->student('Mestrado', 2026137514, 2026);

        $this->assertSame(2026, $student->ano_ingresso);
        $this->assertSame(2028, $student->ano_limite);
        $this->assertSame(StudentDefenseStatus::NO_PRAZO, $student->status_prazo);
        $this->assertFalse($student->is_atrasado);
    }

    public function test_current_deadline_year_is_not_classified_as_overdue(): void
    {
        $student = $this->student('Mestrado', 2024121388, 2024);

        $this->assertSame(2026, $student->ano_limite);
        $this->assertSame(StudentDefenseStatus::ANO_LIMITE, $student->status_prazo);
        $this->assertFalse($student->is_atrasado);
    }

    public function test_doctorate_uses_a_four_year_deadline(): void
    {
        $student = $this->student('Doutorado', 2022131388, 2022);

        $this->assertSame(2026, $student->ano_limite);
        $this->assertSame(StudentDefenseStatus::ANO_LIMITE, $student->status_prazo);
    }

    public function test_student_is_overdue_only_after_the_deadline_year(): void
    {
        $student = $this->student('Mestrado', 2023121388, 2023);

        $this->assertSame(2025, $student->ano_limite);
        $this->assertSame(StudentDefenseStatus::ATRASADO, $student->status_prazo);
        $this->assertTrue($student->is_atrasado);
    }

    public function test_a_recorded_defense_takes_precedence_over_the_deadline(): void
    {
        $student = $this->student('Mestrado', 2023121388, 2023);
        $student->defended_at = '2025-11-20';

        $this->assertSame(StudentDefenseStatus::CONCLUIDO, $student->status_prazo);
        $this->assertFalse($student->is_atrasado);
    }

    public function test_null_defense_record_does_not_mark_student_as_defended(): void
    {
        $student = $this->student('Mestrado', 2023121388, 2023);
        $student->setRelation('defenses', new EloquentCollection([
            (new Defense)->forceFill(['defended_at' => null]),
        ]));

        $this->assertSame(StudentDefenseStatus::ATRASADO, $student->status_prazo);
    }

    public function test_stored_enrollment_year_is_used_for_legacy_registration(): void
    {
        $student = $this->student('Mestrado', 217219134, 2017);

        $this->assertSame(2017, $student->ano_ingresso);
        $this->assertSame(2019, $student->ano_limite);
        $this->assertSame(StudentDefenseStatus::ATRASADO, $student->status_prazo);
    }

    public function test_registration_extraction_ignores_whitespace_and_rejects_invalid_formats(): void
    {
        $this->assertSame(2023, User::extractEnrollmentYear(' 2023 121388 '));
        $this->assertSame(2017, User::extractEnrollmentYear('217 219 134'));
        $this->assertNull(User::extractEnrollmentYear('317219134'));
        $this->assertNull(User::extractEnrollmentYear('20231213'));
        $this->assertSame(2027, User::extractEnrollmentYear('2027131388'));
    }

    public function test_invalid_registration_has_undefined_status(): void
    {
        $student = $this->student('Mestrado', null, null);

        $this->assertNull($student->ano_ingresso);
        $this->assertNull($student->ano_limite);
        $this->assertSame(StudentDefenseStatus::INDEFINIDO, $student->status_prazo);
        $this->assertFalse($student->is_atrasado);
    }

    public function test_missing_stored_year_does_not_fall_back_to_registration(): void
    {
        $student = $this->student('Mestrado', 2023121388, null);

        $this->assertNull($student->ano_ingresso);
        $this->assertSame(StudentDefenseStatus::INDEFINIDO, $student->status_prazo);
    }

    public function test_estimated_legacy_defense_date_does_not_mark_student_as_defended(): void
    {
        $student = $this->student('Mestrado', 2023121388, 2023);
        $student->defended_at = User::ESTIMATED_DEFENSE_DATE;

        $this->assertSame(StudentDefenseStatus::ATRASADO, $student->status_prazo);
    }

    public function test_stored_enrollment_year_takes_precedence_over_registration(): void
    {
        $student = $this->student('Mestrado', 2024121388, 2017);

        $this->assertSame(2017, $student->ano_ingresso);
        $this->assertSame(2019, $student->ano_limite);
        $this->assertSame(StudentDefenseStatus::ATRASADO, $student->status_prazo);
    }

    private function student(
        string $courseName,
        int|string|null $registration,
        ?int $enrollmentYear,
    ): User
    {
        $student = (new User)->forceFill([
            'type' => UserType::STUDENT,
            'registration' => $registration,
            'enrollment_year' => $enrollmentYear,
        ]);
        $student->setRelation('course', (new Course)->forceFill(['name' => $courseName]));
        $student->setRelation('defenses', new EloquentCollection);

        return $student;
    }
}
