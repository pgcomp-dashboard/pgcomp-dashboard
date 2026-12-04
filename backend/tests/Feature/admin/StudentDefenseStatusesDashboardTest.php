<?php

namespace Tests\Feature\Admin;

use App\Enums\UserType;
use App\Models\Course;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class StudentDefenseStatusesDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_returns_counts_for_each_defense_status(): void
    {
        $course = Course::firstOrCreate(['name' => 'Mestrado']);
        $admin = User::factory()->admin()->create([
            'type' => UserType::PROFESSOR,
            'is_approved' => true,
        ]);

        User::factory()->create([
            'course_id' => $course->id,
            'registration' => '2023121388',
            'enrollment_year' => 2023,
            'defended_at' => '2025-11-20',
        ]);
        User::factory()->create([
            'course_id' => $course->id,
            'registration' => '2023121389',
            'enrollment_year' => 2023,
        ]);
        User::factory()->create([
            'course_id' => $course->id,
            'registration' => '2024121388',
            'enrollment_year' => 2024,
        ]);
        User::factory()->create([
            'course_id' => $course->id,
            'registration' => '2025131388',
            'enrollment_year' => 2025,
        ]);
        User::factory()->create([
            'course_id' => $course->id,
            'registration' => '12345678',
            'enrollment_year' => null,
        ]);

        Carbon::setTestNow('2026-12-03');
        try {
            $this->actingAs($admin)
                ->getJson('/api/admin/dashboard/student-defense-statuses')
                ->assertOk()
                ->assertExactJson([
                    ['status' => 'CONCLUIDO', 'count' => 1],
                    ['status' => 'ATRASADO', 'count' => 1],
                    ['status' => 'ANO_LIMITE', 'count' => 1],
                    ['status' => 'NO_PRAZO', 'count' => 1],
                    ['status' => 'INDEFINIDO', 'count' => 1],
                ]);
        } finally {
            Carbon::setTestNow();
        }
    }
}
