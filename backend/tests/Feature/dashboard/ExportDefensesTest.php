<?php

namespace Tests\Feature\Dashboard;

use App\Enums\UserRelationType;
use App\Enums\UserType;
use App\Models\Course;
use App\Models\Defense;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ExportDefensesTest extends TestCase
{
    use RefreshDatabase;

    public function test_exports_defenses_student_fields_and_advisor_links_as_json()
    {
        $course = Course::firstOrCreate(['name' => 'Doutorado']);
        $professor = User::factory()->create(['type' => UserType::PROFESSOR]);
        $student = User::factory()->create([
            'type' => UserType::STUDENT,
            'name' => 'Ana Araújo',
            'course_id' => $course->id,
            'defended_at' => '2020-09-24',
        ]);
        $student->advisors()->attach($professor->id, ['relation_type' => UserRelationType::ADVISOR->value]);
        Defense::create(['user_id' => $student->id, 'course_id' => $course->id, 'defended_at' => '2020-09-24', 'type' => Defense::TYPE_DOUTORADO]);

        Artisan::call('defenses:export');
        $snapshot = json_decode(Artisan::output(), true);

        $this->assertSame(User::max('id'), $snapshot['max_user_id']);
        $this->assertSame('2020-09-24', $snapshot['defenses'][0]['defended_at']);
        $this->assertSame(['Ana Araújo'], array_column($snapshot['students'], 'name'));
        $this->assertSame('2020-09-24', $snapshot['students'][0]['defended_at']);
        $this->assertSame($professor->id, $snapshot['student_links'][0]['professor_user_id']);
    }

    public function test_does_not_change_anything()
    {
        $student = User::factory()->create(['type' => UserType::STUDENT, 'defended_at' => '2021-01-01']);
        Defense::create(['user_id' => $student->id, 'defended_at' => '2021-01-01', 'type' => Defense::TYPE_MESTRADO]);

        Artisan::call('defenses:export');

        $this->assertSame(1, Defense::count());
        $this->assertSame('2021-01-01', $student->fresh()->defended_at);
    }
}
