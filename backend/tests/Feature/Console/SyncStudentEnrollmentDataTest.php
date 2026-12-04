<?php

namespace Tests\Feature\Console;

use App\Enums\UserType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SyncStudentEnrollmentDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_students_get_enrollment_year_from_registration_immediately(): void
    {
        $modern = User::factory()->create([
            'type' => UserType::STUDENT,
            'registration' => 2026100766,
        ]);
        $legacy = User::factory()->create([
            'type' => UserType::STUDENT,
            'registration' => 218222089,
        ]);

        $this->assertSame(2026, $modern->enrollment_year);
        $this->assertSame(2018, $legacy->enrollment_year);
    }

    public function test_infers_year_from_both_formats_and_preserves_semester_values(): void
    {
        $legacy = User::factory()->create([
            'type' => UserType::STUDENT,
            'registration' => 218222089,
            'enrollment_semester' => 2,
        ]);
        $modern = User::factory()->create([
            'type' => UserType::STUDENT,
            'registration' => 2026100766,
        ]);

        $this->artisan('students:sync-enrollment-data')->assertSuccessful();

        $this->assertDatabaseHas('users', [
            'id' => $legacy->id,
            'enrollment_year' => 2018,
            'enrollment_semester' => 2,
        ]);
        $this->assertDatabaseHas('users', [
            'id' => $modern->id,
            'enrollment_year' => 2026,
            'enrollment_semester' => null,
        ]);
    }

    public function test_preserves_existing_year_and_skips_unrecognized_registration(): void
    {
        $existing = User::factory()->create([
            'type' => UserType::STUDENT,
            'registration' => 218222089,
            'enrollment_year' => 2017,
            'enrollment_semester' => 1,
        ]);
        $unrecognized = User::factory()->create([
            'type' => UserType::STUDENT,
            'registration' => 317219134,
        ]);

        $this->artisan('students:sync-enrollment-data')
            ->expectsOutputToContain('Matrículas sem formato reconhecido')
            ->assertSuccessful();

        $this->assertDatabaseHas('users', [
            'id' => $existing->id,
            'enrollment_year' => 2017,
            'enrollment_semester' => 1,
        ]);
        $this->assertDatabaseHas('users', [
            'id' => $unrecognized->id,
            'enrollment_year' => null,
            'enrollment_semester' => null,
        ]);
    }
}
