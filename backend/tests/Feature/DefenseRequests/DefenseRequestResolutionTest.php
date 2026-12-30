<?php

namespace Tests\Feature\DefenseRequests;

use App\Domain\DefenseRequests\DefenseRequestForms;
use App\Domain\DefenseRequests\DefenseRequestRules;
use App\Enums\DefenseRequestStatus;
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
        return ['user_id' => null, 'name' => $name, 'affiliation' => 'UFPE', 'lattes' => 'http://lattes.cnpq.br/'.crc32($name), 'email' => 'p'.crc32($name).'@example.org'];
    }

    private function internal(string $name): array
    {
        return ['user_id' => null, 'name' => $name, 'affiliation' => 'PGCOMP/UFBA', 'lattes' => 'http://lattes.cnpq.br/'.crc32($name), 'email' => 'p'.crc32($name).'@example.org'];
    }

    private function advisorMember(): array
    {
        return ['user_id' => $this->advisor->id, 'name' => $this->advisor->name, 'affiliation' => 'PGCOMP/UFBA', 'lattes' => 'http://lattes.cnpq.br/9', 'email' => 'orientador@example.org'];
    }

    /** Tudo válido, com $titulares e $suplentes indicados (externos por padrão). */
    private function answers(string $type, array $titulares, array $suplentes, bool $withAdvisor = true): array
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
        // O orientador vem como Titular 1.
        if ($withAdvisor) {
            array_unshift($titulares, $this->advisorMember());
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
        $type = 'masters_defense';
        $others = [$this->external('T2'), $this->external('T3')];
        $subs = [$this->external('S1'), $this->external('S2')];

        foreach ([$this->advisorMember(), $this->internal('T1')] as $first) {
            $four = $this->answers($type, [$first, ...$others], [$subs[0]], withAdvisor: false);
            $response = $this->submitFor($this->master, $type, $four)->assertStatus(422)
                ->assertJsonFragment(['field' => 'data.substitute_2'])
                ->assertJsonFragment(['field' => 'data.committee']);
            $this->assertStringContainsString('Falta 1 indicado', $this->errors($response));
            $this->assertContains(['data.committee', 'Falta 1 indicado (mínimo 5 no total).'], DefenseRequestRules::composition($this->master, $type, $four));
        }

        $five = $this->answers($type, $others, $subs);
        $this->submitFor($this->master, $type, $five)->assertCreated();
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

    /** Art. 8º: defesa de doutorado pede 4 titulares, 2 deles externos. */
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
            ['user_id' => $helena->id, 'name' => $helena->name, 'affiliation' => 'UFPE', 'lattes' => 'http://lattes.cnpq.br/1', 'email' => 'h@example.org'],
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
        $comOrcid[2] = ['user_id' => null, 'name' => 'Researcher Abroad', 'affiliation' => 'TU Delft', 'lattes' => 'https://orcid.org/0000-0002-1825-0097', 'email' => 'r@example.org'];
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

    /** Art. 3º: menos de 30 dias não bloqueia (o wizard avisa) e data passada também vale; vazia ou inválida, não. */
    public function test_art_3_short_notice_and_past_dates_are_accepted(): void
    {
        $base = $this->answers('masters_qualification', [$this->external('T1'), $this->external('T2'), $this->external('T3')], [$this->external('S1'), $this->external('S2')]);
        $today = now(DefenseRequestForms::TIMEZONE);

        foreach ([['date' => null], ['date' => '10/12/2026'], ['time' => null], ['time' => '9h']] as $invalid) {
            $response = $this->submitFor($this->master, 'masters_qualification', $invalid + $base)->assertStatus(422);
            $this->assertSame('data.'.array_key_first($invalid), $response->json('errors.0.field'));
        }

        foreach ([-400, -1, 0, 7, 29, 30] as $days) {
            $this->submitFor($this->master, 'masters_qualification', ['date' => $today->copy()->addDays($days)->format('Y-m-d')] + $base)->assertCreated();
            DefenseRequest::query()->delete(); // arquiva: libera o mesmo tipo
        }
    }

    /** Cada declaração do orientador é obrigatória nos 4 tipos; as duas retiradas não existem mais. */
    public function test_advisor_declarations_are_required(): void
    {
        $expected = ['confirm_doctors', 'confirm_affiliations', 'confirm_no_conflict', 'confirm_full_text'];
        $defense = [...$expected, 'confirm_english', 'confirm_no_pending', 'confirm_alumni_form'];
        foreach (['masters_qualification' => $expected, 'masters_defense' => $defense, 'doctoral_qualification' => $expected, 'doctoral_defense' => $defense] as $type => $keys) {
            $student = str_starts_with($type, 'masters') ? $this->master : $this->doctor;
            $this->assertSame($keys, collect(DefenseRequestForms::get($type)['fields'])->where('type', 'confirm')->pluck('key')->all(), $type);
            $base = $this->answers($type, [$this->external('T1'), $this->external('T2'), $this->external('T3')], [$this->external('S1'), $this->external('S2')]);
            foreach ($keys as $key) {
                $this->submitFor($student, $type, [$key => false] + $base)->assertStatus(422);
            }
            // Um cliente antigo ainda pode mandar as retiradas: são ignoradas.
            $answers = $this->submitFor($student, $type, ['confirm_aware' => false, 'confirm_co_advisor_joins' => true] + $base)->assertCreated()->json('data.answers');
            $this->assertArrayNotHasKey('confirm_aware', $answers);
            $this->assertArrayNotHasKey('confirm_co_advisor_joins', $answers);
        }
        $this->assertSame(4, DefenseRequest::count());
    }

    /** Número da resolução e artigos não aparecem no formulário nem nas mensagens da API. */
    public function test_no_visible_resolution_citation(): void
    {
        $texts = [json_encode(DefenseRequestForms::all(), JSON_UNESCAPED_UNICODE)];
        foreach (DefenseRequestForms::types() as $type) {
            $student = str_starts_with($type, 'masters') ? $this->master : $this->doctor;
            $short = $this->answers($type, [$this->internal('I1')], [$this->external('S1')]);
            $texts[] = $this->submitFor($student, $type, $short)->assertStatus(422)->getContent();
            $texts[] = $this->submitFor($student, $type, [])->assertStatus(422)->getContent();
            // Regras de conteúdo direto: banca incompleta.
            $texts[] = json_encode(DefenseRequestRules::forReview($student, $type, $short), JSON_UNESCAPED_UNICODE);

            $valid = $this->answers($type, [$this->external('T1'), $this->external('T2'), $this->external('T3')], [$this->external('S1'), $this->external('S2')]);
            $this->submitFor($student, $type, $valid)->assertCreated();
            $texts[] = $this->submitFor($student, $type, $valid)->assertStatus(422)->getContent(); // duplicata
        }
        foreach ($texts as $text) {
            $text = preg_replace_callback('/\\\\u([0-9a-f]{4})/i', fn ($m) => mb_chr(hexdec($m[1])), $text);
            $this->assertDoesNotMatchRegularExpression('/resolução|\barts?\.|§|05\/2026/iu', $text);
        }
    }

    /** Solicitação v2, com as confirmações retiradas já gravadas, continua abrindo e sendo revisada. */
    public function test_v2_request_with_removed_confirmations_still_opens(): void
    {
        $data = $this->answers('masters_defense', [$this->external('T1'), $this->external('T2'), $this->external('T3')], [$this->external('S1'), $this->external('S2')]);
        $request = DefenseRequest::create([
            'user_id' => $this->master->id, 'student_user_id' => $this->master->id, 'advisor_user_id' => $this->advisor->id,
            'type' => 'masters_defense', 'schema_version' => 2, 'status' => DefenseRequestStatus::AWAITING_ADVISOR,
            'data' => $data + ['confirm_aware' => true, 'confirm_co_advisor_joins' => true],
        ]);

        $this->actingAs($this->advisor)->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.0.id', $request->id)
            ->assertJsonPath('data.0.schema_version', 2)
            ->assertJsonPath('data.0.answers.confirm_aware', true);

        $this->actingAs($this->advisor)->putJson(self::URL."/{$request->id}", ['version' => DefenseRequest::withTrashed()->find($request->id)->version, 'type' => 'masters_defense', 'data' => $data])->assertOk()
            ->assertJsonPath('data.schema_version', DefenseRequestForms::VERSION)
            ->assertJsonMissingPath('data.answers.confirm_aware');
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
