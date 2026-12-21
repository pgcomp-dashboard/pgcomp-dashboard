<?php

namespace Tests\Feature\Dashboard;

use App\Enums\UserType;
use App\Models\Course;
use App\Models\Defense;
use App\Models\User;
use App\Services\SigaaDefenseImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SigaaDefenseImporterTest extends TestCase
{
    use RefreshDatabase;

    private Course $mestrado;

    private Course $doutorado;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mestrado = Course::firstOrCreate(['name' => 'Mestrado']);
        $this->doutorado = Course::firstOrCreate(['name' => 'Doutorado']);
    }

    private function scraped(string $student, Course $course, string $date): array
    {
        return ['course_id' => $course->id, 'student' => $student, 'title' => 'T', 'teacher' => 'Ninguem', 'date' => $date, 'programId' => 1820];
    }

    private function import(array $defenses): array
    {
        return app(SigaaDefenseImporter::class)->import($defenses);
    }

    public function test_records_a_defense_row_for_an_active_student()
    {
        $student = User::factory()->create(['type' => UserType::STUDENT, 'name' => 'Ana Souza', 'course_id' => $this->mestrado->id, 'is_protected' => false]);

        $this->import([$this->scraped('Ana Souza', $this->mestrado, '2026-08-03')]);

        $defense = Defense::where('user_id', $student->id)->sole();
        $this->assertSame('2026-08-03', $defense->defended_at->toDateString());
        $this->assertSame(Defense::TYPE_MESTRADO, $defense->type);
        $this->assertSame('2026-08-03', $student->fresh()->defended_at);
    }

    public function test_keeps_both_defenses_of_a_student_with_masters_and_doctorate()
    {
        $student = User::factory()->create(['type' => UserType::STUDENT, 'name' => 'Bruno Lima', 'course_id' => $this->doutorado->id, 'is_protected' => false]);

        $this->import([
            $this->scraped('Bruno Lima', $this->doutorado, '2026-04-08'),
            $this->scraped('Bruno Lima', $this->mestrado, '2020-10-26'),
        ]);

        $this->assertEqualsCanonicalizing(
            [Defense::TYPE_DOUTORADO, Defense::TYPE_MESTRADO],
            Defense::where('user_id', $student->id)->pluck('type')->all(),
        );
        $fresh = $student->fresh();
        $this->assertSame('2026-04-08', $fresh->defended_at);
        $this->assertSame($this->doutorado->id, $fresh->course_id);
    }

    public function test_a_defense_listed_twice_in_sigaa_counts_once()
    {
        $this->import([
            $this->scraped('Carla Reis', $this->mestrado, '2026-05-19'),
            $this->scraped('Carla Reis', $this->mestrado, '2026-05-19'),
        ]);

        $this->assertSame(1, Defense::count());
    }

    public function test_replaces_the_estimated_date_with_the_real_one()
    {
        $student = User::factory()->create([
            'type' => UserType::STUDENT,
            'name' => 'Davi Rocha',
            'course_id' => $this->mestrado->id,
            'defended_at' => User::ESTIMATED_DEFENSE_DATE,
            'is_protected' => false,
        ]);
        Defense::create(['user_id' => $student->id, 'course_id' => $this->mestrado->id, 'defended_at' => User::ESTIMATED_DEFENSE_DATE, 'type' => Defense::TYPE_MESTRADO]);

        $this->import([$this->scraped('Davi Rocha', $this->mestrado, '2023-07-17')]);

        $this->assertSame('2023-07-17', Defense::where('user_id', $student->id)->sole()->defended_at->toDateString());
        $this->assertSame('2023-07-17', $student->fresh()->defended_at);
    }

    public function test_records_the_defense_of_a_protected_student_without_touching_its_record()
    {
        $student = User::factory()->create([
            'type' => UserType::STUDENT,
            'name' => 'Eva Nunes',
            'course_id' => $this->doutorado->id,
            'defended_at' => '2026-03-04',
            'is_protected' => true,
        ]);

        $result = $this->import([$this->scraped('Eva Nunes', $this->mestrado, '2019-03-25')]);

        $this->assertSame(['Eva Nunes'], $result['protected_kept']);
        $this->assertSame(Defense::TYPE_MESTRADO, Defense::where('user_id', $student->id)->sole()->type);
        $fresh = $student->fresh();
        $this->assertSame('2026-03-04', $fresh->defended_at);
        $this->assertSame($this->doutorado->id, $fresh->course_id);
    }

    public function test_fixes_a_legacy_row_with_the_date_of_one_defense_and_the_course_of_the_other()
    {
        $student = User::factory()->create(['type' => UserType::STUDENT, 'name' => 'Rui Melo', 'course_id' => $this->doutorado->id]);
        Defense::create(['user_id' => $student->id, 'course_id' => $this->doutorado->id, 'defended_at' => '2019-03-25', 'type' => Defense::TYPE_DOUTORADO]);

        $this->import([
            $this->scraped('Rui Melo', $this->doutorado, '2026-03-04'),
            $this->scraped('Rui Melo', $this->mestrado, '2019-03-25'),
        ]);

        $this->assertEqualsCanonicalizing(
            ['doutorado 2026-03-04', 'mestrado 2019-03-25'],
            Defense::where('user_id', $student->id)->get()->map(fn ($d) => "{$d->type} {$d->defended_at->toDateString()}")->all(),
        );
    }

    public function test_command_imports_a_json_file_resolving_the_course_by_name()
    {
        $file = tempnam(sys_get_temp_dir(), 'defenses');
        file_put_contents($file, json_encode([
            ['course_id' => 999, 'course' => 'Doutorado', 'student' => 'Ivo Dias', 'teacher' => 'Ninguem', 'date' => '2026-12-17'],
        ]));

        $this->artisan('defenses:import-sigaa', ['file' => $file, '--dry-run' => true])->assertSuccessful();
        $this->assertSame(0, Defense::count());

        $this->artisan('defenses:import-sigaa', ['file' => $file])->assertSuccessful();
        $defense = Defense::sole();
        $this->assertSame($this->doutorado->id, $defense->course_id);
        $this->assertSame(Defense::TYPE_DOUTORADO, $defense->type);

        unlink($file);
    }

    public function test_command_reads_the_json_from_a_gzip_base64_option()
    {
        $json = json_encode([
            ['course' => 'Mestrado', 'student' => 'Téo Araújo', 'teacher' => 'Ninguem', 'date' => '2026-08-17'],
        ]);

        $this->artisan('defenses:import-sigaa', ['--base64' => base64_encode(gzencode($json))])->assertSuccessful();

        $this->assertSame('Téo Araújo', Defense::sole()->user->name);
    }

    public function test_command_rejects_an_invalid_base64_payload()
    {
        $this->artisan('defenses:import-sigaa', ['--base64' => 'isto-nao-e-gzip'])
            ->expectsOutput('JSON vazio ou inválido.')
            ->assertFailed();
    }

    public function test_removes_a_legacy_row_filed_under_the_wrong_course()
    {
        $student = User::factory()->create(['type' => UserType::STUDENT, 'name' => 'Lia Prado', 'course_id' => $this->doutorado->id]);
        Defense::create(['user_id' => $student->id, 'course_id' => $this->doutorado->id, 'defended_at' => '2025-06-05', 'type' => Defense::TYPE_DOUTORADO]);

        $this->import([$this->scraped('Lia Prado', $this->mestrado, '2025-06-05')]);

        $this->assertSame(Defense::TYPE_MESTRADO, Defense::where('user_id', $student->id)->sole()->type);
    }
}
