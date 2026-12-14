<?php

namespace Tests\Feature;

use App\Domain\Alumni\AlumniSurveyForm;
use App\Enums\UserRelationType;
use App\Enums\UserType;
use App\Models\AlumniResponse;
use App\Models\Course;
use App\Models\User;
use App\Models\UserEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AlumniSurveyTest extends TestCase
{
    use RefreshDatabase;

    private ?User $alumnus = null;

    /** Respostas de quem só trabalha: a seção de estudo não se aplica. */
    private function answers(array $overrides = []): array
    {
        $yesNo = array_fill_keys([
            'promoted', 'led', 'patents', 'startups', 'coordinated_project', 'program_committee', 'journal_reviewer',
            'editorial_board', 'partnerships', 'social_products', 'innovation', 'research_development', 'teaching',
        ], 'Não');

        return array_merge([
            'full_name' => 'Ana Souza',
            'ufba_email' => 'Ana.Souza@ufba.br',
            'alternative_email' => 'ana@example.org',
            'advisor_name' => 'Carla Mendes',
            'course' => 'Mestrado',
            'start_year' => 2019,
            'end_year' => 2021,
            'research_line' => 'Engenharia de Software',
            'area' => 'Engenharia de Software',
            'had_scholarship' => 'Sim',
            'scholarship_agency' => 'CAPES',
            'dedication' => 'Tempo total',
            'training_rating' => 9,
            'met_expectations' => 'Sim',
            'occupation' => 'Só trabalho',
            'work_country' => 'Brasil',
            'company_nature' => 'Empresa privada',
            'roles' => ['Desenvolvedor', 'Pesquisador'],
            'salary_before' => 'Entre 1 e 2 salários mínimos',
            'salary_after' => 'Mais de 5 salários mínimos',
            'would_recommend' => 'Sim',
        ], $yesNo, $overrides);
    }

    private function submit(array $overrides = [], array $extra = [])
    {
        return $this->actingAs($this->alumnus())->postJson('/api/portal/alumni-responses', ['data' => $this->answers($overrides), ...$extra]);
    }

    private function fieldsWithError($response): array
    {
        return collect($response->json('errors'))->pluck('field')->unique()->values()->all();
    }

    /** Quem responde: sempre a mesma conta dentro de um teste. */
    private function alumnus(): User
    {
        return $this->alumnus ??= User::factory()->create(['type' => UserType::STUDENT]);
    }

    private function admin(): User
    {
        return User::factory()->admin()->create(['is_approved' => true]);
    }

    // ── Formulário ────────────────────────────────────────────────────────────

    public function test_logged_in_user_gets_the_form_schema(): void
    {
        $schema = $this->actingAs($this->alumnus())->getJson('/api/portal/alumni-form')->assertOk()->json();

        $this->assertSame(AlumniSurveyForm::VERSION, $schema['version']);
        $this->assertSame(['identification', 'study', 'work', 'recent', 'feedback'], array_column($schema['sections'], 'key'));
        $this->assertSame(['field' => 'occupation', 'in' => ['Só trabalho', 'Trabalho e estudo']], $schema['sections'][2]['when']);
        // As 46 perguntas do Google Form.
        $this->assertCount(46, AlumniSurveyForm::fields());
    }

    public function test_advisor_question_lists_the_professors_of_the_portal_and_still_takes_a_typed_name(): void
    {
        User::factory()->create(['type' => UserType::PROFESSOR, 'name' => 'Vaninha Vieira']);
        User::factory()->create(['type' => UserType::PROFESSOR, 'name' => 'Christina Chavez']);
        User::factory()->create(['type' => UserType::STUDENT, 'name' => 'Aluno Qualquer']);

        $fields = collect($this->actingAs($this->alumnus())->getJson('/api/portal/alumni-form')->assertOk()->json('sections.0.fields'));
        $advisor = $fields->firstWhere('key', 'advisor_name');

        $this->assertSame('combo', $advisor['type']);
        $this->assertSame(['Christina Chavez', 'Vaninha Vieira'], $advisor['options']);
        // Orientador que já saiu do portal: o nome digitado vale.
        $this->submit(['advisor_name' => 'Docente Aposentado'])->assertCreated();
    }

    // ── Preenchimento automático ──────────────────────────────────────────────

    public function test_logged_in_alumnus_gets_what_the_portal_already_knows(): void
    {
        $course = Course::create(['name' => 'Doutorado']);
        $advisor = User::factory()->create(['type' => UserType::PROFESSOR, 'name' => 'Christina Chavez']);
        $student = User::factory()->create([
            'type' => UserType::STUDENT, 'name' => 'Bia Lima', 'email' => 'bia@gmail.com',
            'course_id' => $course->id, 'enrollment_year' => 2019, 'defended_at' => '2023-08-10',
        ]);
        UserEmail::create(['user_id' => $student->id, 'email' => 'bia.lima@ufba.br']);
        $advisor->advisedes()->attach($student->id, ['relation_type' => UserRelationType::ADVISOR->value]);

        $answers = $this->actingAs($student)->getJson('/api/portal/alumni-prefill')->assertOk()->json('answers');

        $this->assertSame([
            'full_name' => 'Bia Lima',
            // O e-mail da UFBA é o que termina em ufba.br, esteja ele como principal ou secundário.
            'ufba_email' => 'bia.lima@ufba.br',
            'alternative_email' => 'bia@gmail.com',
            'advisor_name' => 'Christina Chavez',
            'course' => 'Doutorado',
            'start_year' => 2019,
            'end_year' => 2023,
        ], $answers);
        // Tudo o que vem preenchido passa na validação do próprio formulário.
        $this->submit($answers)->assertCreated();
    }

    public function test_prefill_leaves_out_what_the_portal_does_not_know(): void
    {
        // Sem defesa registrada e sem e-mail da UFBA: essas perguntas ficam para a pessoa.
        $student = User::factory()->create(['type' => UserType::STUDENT, 'name' => 'Caio Reis', 'email' => 'caio@gmail.com', 'defended_at' => null]);

        $answers = $this->actingAs($student)->getJson('/api/portal/alumni-prefill')->assertOk()->json('answers');

        $this->assertSame('caio@gmail.com', $answers['alternative_email']);
        $this->assertArrayNotHasKey('ufba_email', $answers);
        $this->assertArrayNotHasKey('end_year', $answers);
        $this->assertArrayNotHasKey('advisor_name', $answers);
    }

    public function test_the_form_requires_login_and_the_response_is_tied_to_the_account(): void
    {
        $this->getJson('/api/portal/alumni-form')->assertUnauthorized();
        $this->getJson('/api/portal/alumni-prefill')->assertUnauthorized();
        $this->postJson('/api/portal/alumni-responses', ['data' => $this->answers()])->assertUnauthorized();
        $this->assertSame(0, AlumniResponse::count());

        $this->submit()->assertCreated();
        $this->assertSame($this->alumnus()->id, AlumniResponse::sole()->user_id);
    }

    public function test_guest_submits_and_the_answers_are_stored(): void
    {
        $this->submit()->assertCreated()->assertJsonMissingPath('data');

        $response = AlumniResponse::sole();
        $this->assertSame('Ana Souza', $response->full_name);
        // O e-mail da UFBA identifica o egresso: fica em minúsculas.
        $this->assertSame('ana.souza@ufba.br', $response->ufba_email);
        $this->assertSame('Mestrado', $response->course);
        $this->assertSame(2021, $response->end_year);
        $this->assertSame(AlumniSurveyForm::VERSION, $response->schema_version);
        $this->assertSame(['Desenvolvedor', 'Pesquisador'], $response->data['roles']);
        $this->assertSame(9, $response->data['training_rating']);
        $this->assertNull($response->data['faculty_rating']);
    }

    public function test_required_answers_are_enforced_with_the_field_in_the_error(): void
    {
        $response = $this->submit(['full_name' => '', 'training_rating' => null, 'patents' => null])->assertStatus(422);

        $this->assertEqualsCanonicalizing(['data.full_name', 'data.training_rating', 'data.patents'], $this->fieldsWithError($response));
        $this->assertStringContainsString('Nome completo', $response->json('errors.0.description'));
        $this->assertSame(0, AlumniResponse::count());
    }

    public function test_answers_outside_the_options_are_rejected(): void
    {
        $response = $this->submit([
            'course' => 'Graduação',
            'area' => 'Astrologia',
            'roles' => ['Desenvolvedor', 'Astronauta'],
            'training_rating' => 11,
            'work_country' => 'Atlantic Ocean',
        ])->assertStatus(422);

        $this->assertEqualsCanonicalizing(
            ['data.course', 'data.area', 'data.roles.1', 'data.training_rating', 'data.work_country'],
            $this->fieldsWithError($response),
        );
    }

    public function test_ufba_email_and_years_are_checked(): void
    {
        $response = $this->submit(['ufba_email' => 'ana@gmail.com', 'start_year' => 2022, 'end_year' => 2021])->assertStatus(422);
        $this->assertEqualsCanonicalizing(['data.ufba_email', 'data.end_year'], $this->fieldsWithError($response));

        // Endereços antigos de departamento também são da UFBA.
        $this->submit(['ufba_email' => 'ana@dcc.ufba.br'])->assertCreated();
        // Quem ainda não concluiu não é egresso.
        $this->submit(['end_year' => (int) date('Y') + 1])->assertStatus(422);
    }

    public function test_free_text_is_accepted_where_the_form_has_the_other_option(): void
    {
        $this->submit(['scholarship_agency' => 'Fundação Alfa', 'company_nature' => 'ONG'])->assertCreated();

        $this->assertSame('Fundação Alfa', AlumniResponse::sole()->data['scholarship_agency']);
    }

    public function test_work_answers_are_required_only_from_who_works(): void
    {
        $response = $this->submit(['company_nature' => null])->assertStatus(422);
        $this->assertSame(['data.company_nature'], $this->fieldsWithError($response));

        $this->submit(['occupation' => 'Não estudo e nem trabalho', 'company_nature' => null])->assertCreated();
    }

    public function test_scholarship_agency_is_required_only_from_scholarship_holders(): void
    {
        $response = $this->submit(['scholarship_agency' => null])->assertStatus(422);
        $this->assertSame(['data.scholarship_agency'], $this->fieldsWithError($response));

        $this->submit(['had_scholarship' => 'Não', 'scholarship_agency' => null])->assertCreated();
    }

    public function test_answers_from_sections_that_do_not_apply_are_discarded(): void
    {
        // Só estuda: a seção de trabalho some, mesmo que o navegador a envie (até com valor inválido).
        $this->submit([
            'occupation' => 'Só estudo',
            'current_course' => 'Doutorado',
            'study_country' => 'Portugal',
            'company_nature' => 'Empresa privada',
            'work_country' => 'Lugar nenhum',
            'had_scholarship' => 'Não',
            'scholarship_agency' => 'CAPES',
            'intruso' => 'x',
        ])->assertCreated();

        $data = AlumniResponse::sole()->data;
        $this->assertSame('Portugal', $data['study_country']);
        $this->assertNull($data['company_nature']);
        $this->assertNull($data['work_country']);
        $this->assertNull($data['roles']);
        $this->assertNull($data['scholarship_agency']);
        $this->assertArrayNotHasKey('intruso', $data);
    }

    public function test_submissions_are_rate_limited_per_account(): void
    {
        foreach (range(1, 20) as $ignored) {
            $this->submit()->assertCreated();
        }

        $this->submit()->assertStatus(429);
        $this->assertSame(20, AlumniResponse::count());
    }

    // ── Coordenação ───────────────────────────────────────────────────────────

    public function test_only_admins_read_the_responses(): void
    {
        $id = AlumniResponse::create([
            'full_name' => 'Ana Souza', 'ufba_email' => 'ana.souza@ufba.br', 'course' => 'Mestrado', 'end_year' => 2021,
            'data' => $this->answers(), 'schema_version' => AlumniSurveyForm::VERSION,
        ])->id;
        $paths = ['/api/admin/alumni-responses', "/api/admin/alumni-responses/$id", '/api/admin/alumni-dashboard', '/api/admin/alumni-responses/export'];

        foreach ($paths as $path) {
            $this->getJson($path)->assertStatus(401);
        }
        $this->deleteJson("/api/admin/alumni-responses/$id")->assertStatus(401);

        $member = User::factory()->create(['is_approved' => true]);
        foreach ($paths as $path) {
            $this->actingAs($member)->getJson($path)->assertStatus(403);
        }
        $this->actingAs($member)->deleteJson("/api/admin/alumni-responses/$id")->assertStatus(403);
        $this->assertSame(1, AlumniResponse::count());
    }

    public function test_admin_lists_newest_first_and_sees_which_response_is_the_latest_of_each_alumnus(): void
    {
        // Dora respondeu uma vez só e fica no fim da lista, depois de uma resposta substituída.
        $this->submit(['full_name' => 'Dora Reis', 'ufba_email' => 'dora@ufba.br'])->assertCreated();
        $this->submit(['training_rating' => 5])->assertCreated();
        $this->submit(['full_name' => 'Bruno Lima', 'ufba_email' => 'bruno@ufba.br'])->assertCreated();
        // Ana responde de novo (com outra caixa no e-mail): a primeira deixa de ser a mais recente.
        $this->submit(['ufba_email' => 'ANA.SOUZA@UFBA.BR', 'training_rating' => 10])->assertCreated();

        $rows = $this->actingAs($this->admin())->getJson('/api/admin/alumni-responses')->assertOk()->assertJsonCount(4, 'data')->json('data');

        $this->assertSame(['Ana Souza', 'Bruno Lima', 'Ana Souza', 'Dora Reis'], array_column($rows, 'full_name'));
        $this->assertSame([true, true, false, true], array_column($rows, 'is_latest'));
        $this->assertSame(10, $rows[0]['answers']['training_rating']);

        $this->getJson('/api/admin/alumni-responses/'.$rows[2]['id'])->assertOk()
            ->assertJsonPath('data.is_latest', false)->assertJsonPath('data.answers.training_rating', 5);
    }

    public function test_dashboard_counts_one_response_per_alumnus(): void
    {
        $this->submit(['training_rating' => 4, 'patents' => 'Sim', 'would_recommend' => 'Não'])->assertCreated();
        $this->submit(['training_rating' => 10, 'salary_before' => 'Menos de 1 salário mínimo'])->assertCreated();
        $this->submit([
            'full_name' => 'Bruno Lima', 'ufba_email' => 'bruno@ufba.br', 'course' => 'Doutorado', 'end_year' => 2024,
            'occupation' => 'Trabalho e estudo', 'work_country' => 'Portugal', 'company_nature' => 'ONG',
            'training_rating' => 7, 'startups' => 'Sim', 'would_recommend' => null,
        ])->assertCreated();

        $admin = $this->admin();
        $all = $this->actingAs($admin)->getJson('/api/admin/alumni-dashboard')->assertOk()->json();

        $this->assertSame(2, $all['total']);
        $this->assertSame([['name' => 'Mestrado', 'total' => 1], ['name' => 'Doutorado', 'total' => 1]], $all['by_course']);
        $this->assertSame(2, $all['working']);
        $this->assertSame(1, $all['abroad']);
        $this->assertSame(['yes' => 1, 'answered' => 1], $all['recommend']);
        $this->assertSame(['name' => 'Outro', 'total' => 1], collect($all['company_nature'])->last());
        // A primeira resposta de Ana (nota 4, patente) foi substituída pela segunda (nota 10).
        $this->assertEquals(8.5, collect($all['ratings'])->firstWhere('key', 'training_rating')['average']);
        $this->assertSame(0, collect($all['impact'])->firstWhere('key', 'patents')['yes']);
        $this->assertSame(1, collect($all['impact'])->firstWhere('key', 'startups')['yes']);
        $this->assertSame(['name' => 'Menos de 1 salário mínimo', 'before' => 1, 'after' => 0], $all['salary'][0]);
        $this->assertSame([['year' => 2021, 'total' => 1], ['year' => 2024, 'total' => 1]], $all['per_end_year']);

        $this->getJson('/api/admin/alumni-dashboard?course=Doutorado')->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/admin/alumni-dashboard?course=Outro')->assertStatus(422);
    }

    public function test_admin_exports_a_spreadsheet_that_does_not_run_formulas(): void
    {
        $this->submit(['advisor_name' => '=HYPERLINK("http://x","clique")'])->assertCreated();

        $response = $this->actingAs($this->admin())->get('/api/admin/alumni-responses/export')->assertOk();
        $csv = $response->streamedContent();
        $lines = explode("\n", trim($csv));

        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('egressos-pgcomp-', $response->headers->get('Content-Disposition'));
        $this->assertCount(2, $lines);
        $this->assertStringContainsString('Nome completo', $lines[0]);
        $this->assertStringContainsString('Ana Souza', $lines[1]);
        $this->assertStringContainsString('Desenvolvedor, Pesquisador', $lines[1]);
        $this->assertStringContainsString("'=HYPERLINK", $lines[1]);
    }

    public function test_admin_deletes_a_response(): void
    {
        $this->submit()->assertCreated();

        $this->actingAs($this->admin())->deleteJson('/api/admin/alumni-responses/'.AlumniResponse::sole()->id)->assertOk();

        $this->assertSame(0, AlumniResponse::count());
    }
}
