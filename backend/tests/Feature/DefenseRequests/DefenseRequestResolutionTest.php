<?php

namespace Tests\Feature\DefenseRequests;

use App\Domain\DefenseRequests\DefenseRequestForms;
use App\Enums\UserRelationType;
use App\Enums\UserType;
use App\Models\Course;
use App\Models\DefenseRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regras da Resolução nº 05/2026-PGCOMP (formação e composição de bancas), uma por teste.
 * https://pgcomp.ufba.br/normas
 */
class DefenseRequestResolutionTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/portal/defense-requests';

    private User $advisor;

    private User $master;

    private User $doctor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->advisor = User::factory()->create(['is_approved' => true, 'type' => UserType::PROFESSOR]);
        $this->master = $this->advisee(Course::create(['name' => 'Mestrado']));
        $this->doctor = $this->advisee(Course::create(['name' => 'Doutorado']));
    }

    private function advisee(Course $course): User
    {
        $student = User::factory()->create(['is_approved' => true, 'type' => UserType::STUDENT, 'course_id' => $course->id]);
        $this->advisor->advisedes()->attach($student->id, ['relation_type' => UserRelationType::ADVISOR->value]);

        return $student;
    }

    private function external(string $name): array
    {
        return ['user_id' => null, 'name' => $name, 'affiliation' => 'UFPE', 'lattes' => 'http://lattes.cnpq.br/'.crc32($name)];
    }

    private function internal(string $name): array
    {
        return ['user_id' => null, 'name' => $name, 'affiliation' => 'PGCOMP/UFBA', 'lattes' => 'http://lattes.cnpq.br/'.crc32($name)];
    }

    /** Tudo válido, com $titulares e $suplentes indicados (externos por padrão). */
    private function answers(string $type, array $titulares, array $suplentes): array
    {
        $data = [];
        foreach (DefenseRequestForms::get($type)['fields'] as $f) {
            $data[$f['key']] = match ($f['type']) {
                'text', 'textarea' => "Valor {$f['key']}",
                'date' => now()->addDays(45)->format('Y-m-d'),
                'time' => '14:00',
                'confirm' => true,
                'member' => null,
            };
        }
        foreach (array_values($titulares) as $i => $m) {
            $data['member_'.($i + 1)] = $m;
        }
        foreach (array_values($suplentes) as $i => $m) {
            $data['substitute_'.($i + 1)] = $m;
        }

        return $data;
    }

    private function submitFor(User $student, string $type, array $data)
    {
        return $this->actingAs($this->advisor)->postJson(self::URL, ['type' => $type, 'student_user_id' => $student->id, 'data' => $data]);
    }

    private function errors($response): string
    {
        return collect($response->json('errors'))->pluck('description')->implode(' | ');
    }

    /** Art. 2º: pelo menos 5 indicados, ao menos 2 suplentes. */
    public function test_art_2_at_least_five_nominees_with_two_substitutes(): void
    {
        $four = $this->answers('masters_qualification', [$this->external('T1'), $this->external('T2')], [$this->external('S1'), $this->external('S2')]);
        $response = $this->submitFor($this->master, 'masters_qualification', $four)->assertStatus(422);
        $this->assertStringContainsString('pelo menos 5', $this->errors($response));

        $five = $this->answers('masters_qualification', [$this->external('T1'), $this->external('T2'), $this->external('T3')], [$this->external('S1'), $this->external('S2')]);
        $this->submitFor($this->master, 'masters_qualification', $five)->assertCreated();
    }

    /** Art. 2º: 5 titulares e 1 suplente não bastam. */
    public function test_art_2_two_substitutes_are_required(): void
    {
        $data = $this->answers('masters_qualification', [$this->external('T1'), $this->external('T2'), $this->external('T3'), $this->external('T4')], [$this->external('S1')]);
        $this->submitFor($this->master, 'masters_qualification', $data)->assertStatus(422);
    }

    /** Art. 5º: qualificação de mestrado não exige externo (o orientador é o docente do PGCOMP). */
    public function test_art_5_masters_qualification_accepts_only_internal_titulares(): void
    {
        $data = $this->answers('masters_qualification', [$this->internal('I1'), $this->internal('I2'), $this->internal('I3')], [$this->internal('S1'), $this->internal('S2')]);
        $this->submitFor($this->master, 'masters_qualification', $data)->assertCreated();
    }

    /** Arts. 6º e 7º: defesa de mestrado e qualificação de doutorado pedem 1 titular externo. */
    public function test_art_6_and_7_need_one_external_titular(): void
    {
        foreach (['masters_defense' => $this->master, 'doctoral_qualification' => $this->doctor] as $type => $student) {
            $none = $this->answers($type, [$this->internal('I1'), $this->internal('I2'), $this->internal('I3')], [$this->external('S1'), $this->external('S2')]);
            $response = $this->submitFor($student, $type, $none)->assertStatus(422);
            $this->assertStringContainsString('externo', $this->errors($response), $type);

            $one = $this->answers($type, [$this->external('E1'), $this->internal('I2'), $this->internal('I3')], [$this->external('S1'), $this->external('S2')]);
            $this->submitFor($student, $type, $one)->assertCreated();
        }
    }

    /** Art. 8º: defesa de doutorado pede 3 titulares além do orientador, 2 deles externos. */
    public function test_art_8_doctoral_defense_needs_two_external_titulares(): void
    {
        $oneExternal = $this->answers('doctoral_defense', [$this->external('E1'), $this->internal('I1'), $this->internal('I2')], [$this->external('S1'), $this->external('S2')]);
        $this->submitFor($this->doctor, 'doctoral_defense', $oneExternal)->assertStatus(422);

        $twoExternal = $this->answers('doctoral_defense', [$this->external('E1'), $this->external('E2'), $this->internal('I1')], [$this->external('S1'), $this->external('S2')]);
        $this->submitFor($this->doctor, 'doctoral_defense', $twoExternal)->assertCreated();
    }

    /** Externo = fora do PGCOMP: docente do portal (user_id) ou afiliação PGCOMP conta como interno. */
    public function test_portal_professor_counts_as_internal(): void
    {
        $helena = User::factory()->create(['is_approved' => true, 'type' => UserType::PROFESSOR]);
        $data = $this->answers('masters_defense', [
            ['user_id' => $helena->id, 'name' => $helena->name, 'affiliation' => 'UFPE', 'lattes' => 'http://lattes.cnpq.br/1'],
            $this->internal('I2'), $this->internal('I3'),
        ], [$this->external('S1'), $this->external('S2')]);

        $this->submitFor($this->master, 'masters_defense', $data)->assertStatus(422);
    }

    /** Art. 1º: Lattes de todo indicado; estrangeiro pode usar ORCID ou perfil institucional. */
    public function test_art_1_lattes_or_orcid_for_every_nominee(): void
    {
        $titulares = [$this->external('T1'), $this->external('T2'), $this->external('T3')];
        $semLattes = $titulares;
        $semLattes[2]['lattes'] = null;
        $this->submitFor($this->master, 'masters_defense', $this->answers('masters_defense', $semLattes, [$this->external('S1'), $this->external('S2')]))->assertStatus(422);

        $comOrcid = $titulares;
        $comOrcid[2] = ['user_id' => null, 'name' => 'Researcher Abroad', 'affiliation' => 'TU Delft', 'lattes' => 'https://orcid.org/0000-0002-1825-0097'];
        $this->submitFor($this->master, 'masters_defense', $this->answers('masters_defense', $comOrcid, [$this->external('S1'), $this->external('S2')]))->assertCreated();
    }

    /** Art. 1º, § 1º, II: palavras-chave obrigatórias nos 4 tipos. */
    public function test_art_1_keywords_are_required(): void
    {
        foreach (DefenseRequestForms::types() as $type) {
            $this->assertTrue(collect(DefenseRequestForms::get($type)['fields'])->firstWhere('key', 'keywords')['required'], $type);
        }
        $data = $this->answers('masters_qualification', [$this->external('T1'), $this->external('T2'), $this->external('T3')], [$this->external('S1'), $this->external('S2')]);
        unset($data['keywords']);
        $this->submitFor($this->master, 'masters_qualification', $data)->assertStatus(422);
    }

    /** Art. 3º: a data prevista fica a pelo menos 30 dias (sessão só 30 dias após a homologação). */
    public function test_art_3_date_at_least_thirty_days_ahead(): void
    {
        $base = $this->answers('masters_qualification', [$this->external('T1'), $this->external('T2'), $this->external('T3')], [$this->external('S1'), $this->external('S2')]);

        $response = $this->submitFor($this->master, 'masters_qualification', ['date' => now()->addDays(29)->format('Y-m-d')] + $base)->assertStatus(422);
        $this->assertStringContainsString('Art. 3º', $this->errors($response));

        $this->submitFor($this->master, 'masters_qualification', ['date' => now()->addDays(30)->format('Y-m-d')] + $base)->assertCreated();
    }

    /** Arts. 2º, 4º e 10º: declarações do orientador (doutores, texto integral, sem impedimento). */
    public function test_advisor_declarations_are_required(): void
    {
        $base = $this->answers('masters_qualification', [$this->external('T1'), $this->external('T2'), $this->external('T3')], [$this->external('S1'), $this->external('S2')]);
        foreach (['confirm_doctors', 'confirm_no_conflict', 'confirm_full_text', 'confirm_aware'] as $key) {
            $this->submitFor($this->master, 'masters_qualification', [$key => false] + $base)->assertStatus(422);
        }
        // Art. 9º: coorientador na mesa é opcional.
        $this->submitFor($this->master, 'masters_qualification', ['confirm_co_advisor_joins' => false] + $base)->assertCreated();
        $this->assertSame(1, DefenseRequest::count());
    }

    /** Art. 2º, § 3º: indeferida (registrada em ata) → arquivar e enviar nova; a mensagem orienta. */
    public function test_art_2_paragraph_3_resubmission_after_rejection(): void
    {
        $data = $this->answers('masters_qualification', [$this->external('T1'), $this->external('T2'), $this->external('T3')], [$this->external('S1'), $this->external('S2')]);
        $id = $this->submitFor($this->master, 'masters_qualification', $data)->assertCreated()->json('data.id');

        $response = $this->submitFor($this->master, 'masters_qualification', $data)->assertStatus(422);
        $this->assertStringContainsString('arquive-a e envie uma nova', $this->errors($response));

        DefenseRequest::findOrFail($id)->delete(); // arquivar (soft delete)
        $this->submitFor($this->master, 'masters_qualification', $data)->assertCreated();
    }
}
