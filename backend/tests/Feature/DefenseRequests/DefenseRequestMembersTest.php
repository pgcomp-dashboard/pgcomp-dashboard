<?php

namespace Tests\Feature\DefenseRequests;

use App\Domain\DefenseRequests\DefenseRequestForms;
use App\Enums\DefenseRequestStatus;
use App\Enums\UserRelationType;
use App\Enums\UserType;
use App\Models\Course;
use App\Models\DefenseRequest;
use App\Models\ExternalMember;
use App\Models\User;
use App\Support\Orcid;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Telescope\Telescope;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Membros da banca: cadastro de externos, e-mail/ORCID/documento e o orientador como titular. */
class DefenseRequestMembersTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/portal/defense-requests';

    private const MEMBERS = self::URL.'/external-members';

    private const ORCID = '0000-0002-1825-0097';

    private const CPF = '529.982.247-25';

    private User $advisor;

    private User $coAdvisor;

    private array $students;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32))]); // o .env.testing não tem chave
        $this->advisor = $this->professor(['name' => 'Ana Orientadora', 'email' => 'ana@ufba.example', 'orcid' => '0000-0001-5109-3700', 'lattes_url' => 'http://lattes.cnpq.br/1']);
        $this->coAdvisor = $this->professor(['name' => 'Carlos Coorientador', 'email' => 'carlos@ufba.example']);
        foreach (['mestrado' => 'Mestrado', 'doutorado' => 'Doutorado'] as $level => $course) {
            $student = $this->person(UserType::STUDENT, ['course_id' => Course::create(['name' => $course])->id]);
            $this->advisor->advisedes()->attach($student->id, ['relation_type' => UserRelationType::ADVISOR->value]);
            $this->coAdvisor->coadviseees()->attach($student->id, ['relation_type' => UserRelationType::CO_ADVISOR->value]);
            $this->students[$level] = $student;
        }
    }

    private function person(UserType $type, array $attrs = []): User
    {
        return User::factory()->create($attrs + ['is_approved' => true, 'type' => $type]);
    }

    private function professor(array $attrs = []): User
    {
        return $this->person(UserType::PROFESSOR, $attrs);
    }

    private function admin(): User
    {
        return tap($this->person(UserType::MANAGER), fn (User $u) => $u->forceFill(['is_admin' => true])->save());
    }

    private function external(string $name = 'Externa Um', array $extra = []): array
    {
        return $extra + ['name' => $name, 'affiliation' => 'UFPE', 'lattes' => 'http://lattes.cnpq.br/'.crc32($name), 'email' => 'p'.crc32($name).'@example.org'];
    }

    private function internal(string $name): array
    {
        return ['affiliation' => 'PGCOMP/UFBA'] + $this->external($name);
    }

    private function advisorMember(array $extra = []): array
    {
        return $extra + ['user_id' => $this->advisor->id, 'name' => $this->advisor->name, 'affiliation' => 'PGCOMP/UFBA', 'lattes' => 'http://lattes.cnpq.br/1', 'email' => 'ana@ufba.example'];
    }

    /** @param list<array> $titulares */
    private function answers(string $type, array $titulares, ?array $suplentes = null): array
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
        foreach ($titulares as $i => $m) {
            $data['member_'.($i + 1)] = $m;
        }
        foreach ($suplentes ?? [$this->external('Suplente 1'), $this->external('Suplente 2')] as $i => $m) {
            $data['substitute_'.($i + 1)] = $m;
        }

        return $data;
    }

    private function titulares(): array
    {
        return [$this->advisorMember(), $this->external('T2'), $this->external('T3'), $this->external('T4')];
    }

    private function student(string $type): User
    {
        return $this->students[DefenseRequestForms::TYPE_MATRIX[$type]['level']];
    }

    private function send(string $type, array $data)
    {
        DefenseRequest::query()->forceDelete(); // cada caso é independente da regra de duplicata

        return $this->actingAs($this->advisor)->postJson(self::URL, ['type' => $type, 'student_user_id' => $this->student($type)->id, 'data' => $data]);
    }

    private function messages($response): string
    {
        return collect($response->json('errors'))->pluck('description')->implode(' | ');
    }

    // ---- cadastro de externos ----------------------------------------------------

    public function test_external_is_saved_without_any_request_and_shows_once_in_a_new_session(): void
    {
        $this->actingAs($this->students['mestrado'])
            ->postJson(self::MEMBERS, $this->external('Zoraide Externa', ['orcid' => 'https://orcid.org/'.self::ORCID, 'document' => self::CPF]))
            ->assertCreated()->assertJsonPath('data.outcome', 'created');
        $this->assertDatabaseCount('defense_requests', 0);
        $this->assertDatabaseHas('external_members', ['name' => 'Zoraide Externa', 'orcid' => self::ORCID]);
        $this->assertSame(0, User::where('name', 'Zoraide Externa')->count());

        // Reaproveitada numa banca, continua aparecendo uma vez só.
        $this->send('masters_defense', $this->answers('masters_defense', [$this->advisorMember(), $this->external('Zoraide Externa'), $this->external('T3'), $this->external('T4')]))->assertCreated();
        $found = $this->actingAs($this->professor())->getJson(self::URL.'/lookup/members?q=zoraide')->assertOk();
        $found->assertJsonCount(1, 'data')->assertJsonPath('data.0.source', 'external')->assertJsonPath('data.0.orcid', self::ORCID)->assertJsonMissingPath('data.0.document');
    }

    public function test_same_email_or_orcid_is_the_same_person(): void
    {
        $me = $this->actingAs($this->advisor);
        $me->postJson(self::MEMBERS, $this->external('Pessoa A', ['email' => 'A@Example.org', 'orcid' => self::ORCID]))->assertCreated();
        // Duplo "Pronto", e-mail em outra caixa e ORCID como link: o mesmo registro.
        $me->postJson(self::MEMBERS, $this->external('Pessoa A', ['email' => 'a@example.org']))->assertOk()->assertJsonPath('data.outcome', 'updated');
        $me->postJson(self::MEMBERS, $this->external('Pessoa A', ['email' => 'novo@example.org', 'orcid' => 'orcid.org/0000000218250097']))->assertStatus(201);
        $this->assertDatabaseCount('external_members', 2); // a edição anterior tirou o ORCID: sem marca em comum

        // Dados de dois registros diferentes: não mistura.
        ExternalMember::where('email', 'a@example.org')->update(['orcid' => null]);
        $me->postJson(self::MEMBERS, $this->external('Pessoa A', ['email' => 'a@example.org', 'orcid' => self::ORCID]))->assertOk()->assertJsonPath('data.outcome', 'kept');
        $this->assertDatabaseCount('external_members', 2);
    }

    public function test_owner_fixes_own_record_and_others_never_overwrite_it(): void
    {
        $id = $this->actingAs($this->advisor)->postJson(self::MEMBERS, $this->external('Dona Certa', ['email' => 'erado@example.org']))->json('data.external_member_id');
        $this->postJson(self::MEMBERS, $this->external('Dona Certa', ['email' => 'certo@example.org', 'external_member_id' => $id]))->assertOk()->assertJsonPath('data.outcome', 'updated');

        foreach ([[], ['external_member_id' => $id], ['external_member_id' => $id, 'email' => 'outro@example.org']] as $extra) {
            $this->actingAs($this->students['mestrado'])
                ->postJson(self::MEMBERS, $extra + $this->external('Dona Certa', ['email' => 'certo@example.org', 'affiliation' => 'INVADIDA']))
                ->assertOk()->assertJsonPath('data.outcome', 'kept');
        }
        $this->assertDatabaseCount('external_members', 1);
        $this->assertDatabaseHas('external_members', ['email' => 'certo@example.org', 'affiliation' => 'UFPE', 'created_by_user_id' => $this->advisor->id]);
    }

    /** id de outro registro não serve para transformar uma pessoa em outra. */
    public function test_another_person_typed_over_an_own_record_becomes_a_new_record(): void
    {
        $id = $this->actingAs($this->advisor)->postJson(self::MEMBERS, $this->external('Primeira'))->json('data.external_member_id');
        $this->postJson(self::MEMBERS, $this->external('Segunda', ['external_member_id' => $id]))->assertCreated();
        $this->assertDatabaseHas('external_members', ['id' => $id, 'name' => 'Primeira']);
    }

    public function test_professor_identity_does_not_become_external(): void
    {
        foreach ([['email' => 'ANA@ufba.example'], ['orcid' => '0000-0001-5109-3700']] as $extra) {
            $this->actingAs($this->students['mestrado'])->postJson(self::MEMBERS, $this->external('Ana Disfarçada', $extra))
                ->assertOk()->assertJsonPath('data.outcome', 'professor');
        }
        $this->assertDatabaseCount('external_members', 0);
    }

    public function test_registry_validates_and_refuses_guests_and_non_admin_managers(): void
    {
        $this->postJson(self::MEMBERS, $this->external())->assertUnauthorized();
        $this->actingAs($this->person(UserType::MANAGER))->postJson(self::MEMBERS, $this->external())->assertForbidden();
        $me = $this->actingAs($this->advisor);
        foreach ([['email' => ''], ['email' => 'sem-arroba'], ['email' => 'a@b'], ['orcid' => '0000-0002-1825-0098'], ['affiliation' => ''], ['lattes' => null], ['lattes' => 'x'], ['lattes' => 'javascript:alert(1)'], ['name' => '']] as $bad) {
            $me->postJson(self::MEMBERS, $bad + $this->external())->assertStatus(422)->assertJsonPath('errors.0.field', array_key_first($bad));
        }
        $this->assertDatabaseCount('external_members', 0);
    }

    // ---- e-mail e ORCID ------------------------------------------------------------

    public static function orcids(): array
    {
        return [
            'número' => ['0000-0002-1825-0097', self::ORCID], 'sem hífens' => ['0000000218250097', self::ORCID],
            'link' => ['https://orcid.org/0000-0002-1825-0097', self::ORCID], 'link http/www/barra' => ['http://www.orcid.org/0000-0002-1825-0097/', self::ORCID],
            'sem esquema, espaços' => [' orcid.org/0000-0002-1825-0097 ', self::ORCID], 'dígito X' => ['0000-0002-1694-233x', '0000-0002-1694-233X'],
            'vazio' => ['', null], 'nulo' => [null, null], 'enfeite' => ['0000-0000-0000-0000', null], 'enfeite link' => ['https://orcid.org/0000-0000-0000-0000', null],
            'dígito errado' => ['0000-0002-1825-0098', false], 'curto' => ['0000-0002-1825', false], 'X no meio' => ['0000-000X-1825-0097', false],
            'outro site' => ['https://evil.org/0000-0002-1825-0097', false], 'texto' => ['abc', false], 'lista' => [['x'], false], 'lixo depois' => ['0000-0002-1825-0097?x', false],
        ];
    }

    #[DataProvider('orcids')]
    public function test_orcid_is_normalized_and_checked(mixed $input, string|null|false $expected): void
    {
        $this->assertSame($expected, Orcid::parse($input));
        $data = $this->answers('masters_defense', $this->titulares());
        $data['member_2']['orcid'] = $input;
        $response = $this->send('masters_defense', $data);
        if ($expected === false) {
            $response->assertStatus(422)->assertJsonPath('errors.0.field', 'data.member_2.orcid');
        } else {
            $response->assertCreated()->assertJsonPath('data.answers.member_2.orcid', $expected);
        }
    }

    public function test_orcid_may_replace_lattes_and_missing_orcid_does_not_block(): void
    {
        $data = $this->answers('masters_defense', $this->titulares());
        $this->send('masters_defense', $data)->assertCreated(); // ninguém tem ORCID
        $data['member_2']['lattes'] = null;
        $this->send('masters_defense', $data)->assertStatus(422)->assertJsonPath('errors.0.field', 'data.member_2.lattes');
        $data['member_2']['orcid'] = '0000-0000-0000-0000';
        $this->send('masters_defense', $data)->assertStatus(422);
        $data['member_2']['orcid'] = self::ORCID;
        $this->send('masters_defense', $data)->assertCreated();
    }

    public function test_email_is_required_for_everyone(): void
    {
        foreach (DefenseRequestForms::types() as $type) {
            foreach (['member_1', 'member_2', 'substitute_1'] as $slot) {
                foreach ([null, '', 'invalido', 'a@b', 'a b@c.org'] as $email) {
                    $data = $this->answers($type, $this->titulares());
                    $data[$slot]['email'] = $email;
                    $this->send($type, $data)->assertStatus(422)->assertJsonPath('errors.0.field', "data.{$slot}.email");
                }
            }
            $this->send($type, $this->answers($type, $this->titulares()))->assertCreated()->assertJsonPath('data.answers.member_1.email', 'ana@ufba.example');
        }
    }

    public function test_professor_brings_registry_data_and_editing_in_the_request_changes_nothing_there(): void
    {
        $helena = $this->professor(['name' => 'Helena Qwzx', 'email' => 'helena@ufba.example', 'orcid' => '0000-0000-0000-0000', 'lattes_url' => 'http://lattes.cnpq.br/7']);
        $member = $this->actingAs($this->advisor)->getJson(self::URL.'/lookup/members?q=Qwzx')->assertOk()
            ->assertJsonPath('data.0.email', 'helena@ufba.example')->assertJsonPath('data.0.orcid', null)->json('data.0');
        $data = $this->answers('masters_defense', $this->titulares());
        $data['member_4'] = ['email' => 'outro@ufba.example', 'orcid' => self::ORCID] + $member;
        $this->send('masters_defense', $data)->assertCreated()->assertJsonPath('data.answers.member_4.email', 'outro@ufba.example');
        $this->assertSame(['helena@ufba.example', '0000-0000-0000-0000'], [$helena->fresh()->email, $helena->fresh()->orcid]);
        $this->assertDatabaseCount('external_members', 0);
    }

    // ---- orientador ------------------------------------------------------------------

    public static function types(): array
    {
        return ['QM' => ['masters_qualification', 0], 'DM' => ['masters_defense', 1], 'QD' => ['doctoral_qualification', 1], 'DD' => ['doctoral_defense', 2]];
    }

    #[DataProvider('types')]
    public function test_composition_with_and_without_the_advisor(string $type, int $externals): void
    {
        $min = DefenseRequestForms::COMPOSITION[$type]['titulares'];
        $people = fn (int $ext, int $int) => [
            ...array_map(fn ($i) => $this->external("Ext {$i}"), $ext ? range(1, $ext) : []),
            ...array_map(fn ($i) => $this->internal("Int {$i}"), $int ? range(1, $int) : []),
        ];
        $subs = fn (int $n) => array_map(fn ($i) => $this->external("Sup {$i}"), range(1, $n));

        // Com o orientador: 5 indicados + ele = 6 nomes.
        $this->send($type, $this->answers($type, [$this->advisorMember(), ...$people(3, 0)], $subs(2)))->assertCreated();
        // 5 nomes contando com ele: só 4 indicados.
        $response = $this->send($type, $this->answers($type, [$this->advisorMember(), ...$people($min - 1, 0)], $subs(4 - ($min - 1) < 2 ? 2 : 4 - ($min - 1))));
        if ($min - 1 + max(2, 4 - ($min - 1)) < 5) {
            $response->assertStatus(422);
            $this->assertStringContainsString('além do orientador', $this->messages($response));
        }
        // O orientador não é externo, mesmo digitado à mão com outra afiliação.
        if ($externals) {
            $typed = ['user_id' => null, 'affiliation' => 'UFPE'] + $this->advisorMember();
            $response = $this->send($type, $this->answers($type, [$typed, ...$people($externals - 1, 4 - $externals)], $subs(2)));
            $this->assertStringContainsString('externo', $this->messages($response->assertStatus(422)));
        }

        // Sem o orientador: mínimo completo, com 1 do PGCOMP.
        $this->send($type, $this->answers($type, $people($min - 1, 1), $subs(2)))->assertCreated();
        $response = $this->send($type, $this->answers($type, $people($min, 0), $subs(2)))->assertStatus(422);
        $this->assertStringContainsString('titular do PGCOMP', $this->messages($response));
        $this->send($type, $this->answers($type, $people($min - 2, 1), $subs(4)))->assertStatus(422);
        if ($externals) {
            $this->send($type, $this->answers($type, $people($externals - 1, $min - $externals + 1), $subs(2)))->assertStatus(422);
        }
    }

    public function test_advisor_never_takes_two_slots_nor_a_substitute_slot_nor_counts_twice(): void
    {
        $type = 'masters_defense';
        $disguises = [
            'cadastro' => $this->advisorMember(['email' => 'x@example.org']),
            'nome' => $this->external('ana  orientadora'),
            'e-mail' => $this->external('Outro Nome', ['email' => 'ANA@ufba.example']),
            'ORCID' => $this->external('Outro Nome', ['orcid' => '0000-0001-5109-3700']),
            'ORCID no Lattes' => $this->external('Outro Nome', ['lattes' => 'https://orcid.org/0000-0001-5109-3700']),
        ];
        foreach ($disguises as $case => $member) {
            $base = [$this->advisorMember(), $this->external('T2'), $this->external('T3'), $this->external('T4'), $member];
            $this->send($type, $this->answers($type, $base))->assertStatus(422)->assertJsonFragment(['field' => 'data.member_5']);
            // Sozinho, disfarçado, também não conta como indicado (4 indicados).
            $response = $this->send($type, $this->answers($type, [$member, $this->external('T2'), $this->external('T3')]))->assertStatus(422);
            $this->assertStringContainsString('falta(m) 1', $this->messages($response), $case);
            // Suplente não.
            $response = $this->send($type, $this->answers($type, [$this->internal('T1'), $this->external('T2'), $this->external('T3')], [$this->external('S1'), $this->external('S2'), $member]));
            $response->assertStatus(422)->assertJsonFragment(['field' => 'data.substitute_3']);
        }
        // Segundo orientador do cadastro não ocupa outra vaga.
        $second = $this->professor(['name' => 'Segundo Orientador']);
        $second->advisedes()->attach($this->student($type)->id, ['relation_type' => UserRelationType::ADVISOR->value]);
        $this->send($type, $this->answers($type, [...$this->titulares(), ['user_id' => $second->id] + $this->external('Segundo Orientador')]))
            ->assertStatus(422)->assertJsonFragment(['field' => 'data.member_5']);
    }

    public function test_coadvisor_stays_out_and_people_are_unique_by_email_and_orcid(): void
    {
        $type = 'masters_defense';
        $cases = [
            ['user_id' => $this->coAdvisor->id] + $this->external('Carlos Coorientador'),
            $this->external('Carlos Coorientador'),
            $this->external('Disfarce', ['email' => 'carlos@ufba.example']),
            $this->external('Outro', ['email' => $this->external('T2')['email']]),
            $this->external('Outro', ['orcid' => self::ORCID]),
        ];
        foreach ($cases as $member) {
            $data = $this->answers($type, [...$this->titulares(), $member]);
            $data['member_3']['orcid'] = 'https://orcid.org/'.self::ORCID;
            $this->send($type, $data)->assertStatus(422)->assertJsonFragment(['field' => 'data.member_5']);
        }
    }

    public function test_student_lookup_brings_the_advisor_ready_for_a_slot_and_removal_persists(): void
    {
        $student = $this->students['mestrado'];
        $this->actingAs($student)->getJson(self::URL.'/lookup/students')->assertOk()
            ->assertJsonPath('data.0.advisors.0.user_id', $this->advisor->id)
            ->assertJsonPath('data.0.advisors.0.email', 'ana@ufba.example')
            ->assertJsonPath('data.0.advisors.0.orcid', '0000-0001-5109-3700')
            ->assertJsonPath('data.0.co_advisors.0.user_id', $this->coAdvisor->id);

        // O discente tira o orientador; na revisão ele não volta.
        $data = $this->answers('masters_defense', [$this->internal('T1'), $this->external('T2'), $this->external('T3')]);
        $id = $this->postJson(self::URL, ['type' => 'masters_defense', 'data' => $data])->assertCreated()->json('data.id');
        $answers = $this->actingAs($this->advisor)->getJson(self::URL."/{$id}")->assertOk()->assertJsonPath('data.advisors.0.user_id', $this->advisor->id)->json('data.answers');
        $this->assertSame('T1', $answers['member_1']['name']);
        $this->assertNull($answers['member_4']);
        $this->putJson(self::URL."/{$id}", ['version' => DefenseRequest::withTrashed()->find($id)->version, 'type' => 'masters_defense', 'data' => $data])->assertOk()->assertJsonPath('data.answers.member_1.name', 'T1');
    }

    // ---- privacidade do documento ------------------------------------------------------

    public function test_document_only_leaves_through_the_editing_endpoints(): void
    {
        $student = $this->students['mestrado'];
        $data = $this->answers('masters_defense', $this->titulares());
        $data['member_2']['document'] = self::CPF;
        $data['member_1']['document'] = 'PASS-AB123456';
        $log = storage_path('logs/laravel.log');
        $offset = is_file($log) ? filesize($log) : 0;
        DB::enableQueryLog();

        $created = $this->actingAs($student)->postJson(self::URL, ['type' => 'masters_defense', 'data' => $data])->assertCreated();
        $id = $created->json('data.id');
        $other = $this->professor();
        $otherStudent = $this->students['doutorado'];
        $admin = $this->admin();

        $open = [];
        $open['abrir (discente)'] = $created;
        foreach (['discente' => $student, 'orientador' => $this->advisor, 'outro docente' => $other, 'outro discente' => $otherStudent, 'admin' => $admin] as $who => $user) {
            $this->actingAs($user);
            $open["lista {$who}"] = $this->getJson(self::URL);
            $open["busca {$who}"] = $this->getJson(self::URL.'/lookup/members?q=T2')->assertJsonCount(in_array($who, ['discente', 'orientador'], true) ? 1 : 0, 'data'); // aguardando: só para quem a edita
            $open["busca pelo CPF {$who}"] = $this->getJson(self::URL.'/lookup/members?q='.urlencode(self::CPF))->assertJsonCount(0, 'data');
            $open["discentes {$who}"] = $this->getJson(self::URL.'/lookup/students');
            $open["formulários {$who}"] = $this->getJson('/api/portal/defense-request-forms');
        }
        $open['lista /admin'] = $this->actingAs($admin)->getJson('/api/admin/defense-requests')->assertOk();

        // Ver para editar: discente da defesa, orientador atual e admin. O resto não.
        $this->actingAs($student)->getJson(self::URL."/{$id}")->assertOk()->assertJsonPath('data.answers.member_2.document', self::CPF);
        foreach ([$other, $otherStudent, $this->coAdvisor] as $user) {
            $open["ver {$user->id}"] = $this->actingAs($user)->getJson(self::URL."/{$id}")->assertForbidden();
            $open["ver admin {$user->id}"] = $this->getJson("/api/admin/defense-requests/{$id}")->assertForbidden();
        }
        $this->actingAs($this->advisor)->getJson(self::URL."/{$id}")->assertOk()->assertJsonPath('data.answers.member_2.document', self::CPF);
        $this->actingAs($admin)->getJson("/api/admin/defense-requests/{$id}")->assertOk()->assertJsonPath('data.answers.member_1.document', 'PASS-AB123456');

        // Erros e transições também não devolvem.
        $bad = $data;
        $bad['member_3']['email'] = 'x';
        $bad['member_2']['document'] = self::CPF.str_repeat('1', 60);
        $open['erro'] = $this->actingAs($this->advisor)->putJson(self::URL."/{$id}", ['version' => DefenseRequest::withTrashed()->find($id)->version, 'type' => 'masters_defense', 'data' => $bad])->assertStatus(422);
        $open['revisar'] = $this->putJson(self::URL."/{$id}", ['version' => DefenseRequest::withTrashed()->find($id)->version, 'type' => 'masters_defense', 'data' => $data])->assertOk();
        // Enviada: os mesmos continuam editando (e vendo); os outros, não. Arquivada: só o admin.
        foreach ([$student, $this->advisor] as $user) {
            $this->actingAs($user)->getJson(self::URL."/{$id}")->assertOk()->assertJsonPath('data.answers.member_2.document', self::CPF);
        }
        $open['ver depois'] = $this->actingAs($other)->getJson(self::URL."/{$id}")->assertForbidden();
        $this->actingAs($this->advisor);
        $open['arquivar'] = $this->deleteJson(self::URL."/{$id}")->assertOk();
        $open['arquivadas'] = $this->getJson(self::URL.'?archived=1')->assertOk();
        $this->actingAs($admin)->getJson("/api/admin/defense-requests/{$id}")->assertOk()->assertJsonPath('data.answers.member_2.document', self::CPF);
        $open['restaurar'] = $this->actingAs($this->advisor)->postJson(self::URL."/{$id}/restore")->assertOk();
        $open['cadastro'] = $this->postJson(self::MEMBERS, $this->external('Com CPF', ['document' => self::CPF]))->assertCreated();

        foreach ($open as $case => $response) {
            $this->assertStringNotContainsString('529.982', $response->getContent(), $case);
            $this->assertStringNotContainsString('AB123456', $response->getContent(), $case);
            if ($case !== 'erro') { // a mensagem de erro cita o nome do campo, nunca o valor
                $this->assertStringNotContainsString('document', $response->getContent(), $case);
            }
        }
        // Banco e SQL: só cifrado; nada em log; e-mails não recebem as respostas.
        // (a própria busca pelo CPF aparece em selects; interessam as gravações)
        $writes = array_filter(DB::getQueryLog(), fn ($q) => ! str_starts_with($q['query'], 'select'));
        $this->assertNotEmpty($writes);
        $this->assertFalse(str_contains(json_encode($writes), '529.982'));
        $this->assertStringNotContainsString('529.982', DB::table('defense_requests')->value('data').json_encode(DB::table('external_members')->get()));
        $this->assertStringNotContainsString('529.982', is_file($log) ? (string) file_get_contents($log, offset: $offset) : '');
        // Telescope (guarda corpo de requisição que falhou) mascara o campo em todas as vagas.
        foreach (DefenseRequestForms::memberKeys() as $key) {
            $this->assertContains("data.{$key}.document", Telescope::$hiddenRequestParameters);
            $this->assertContains("data.answers.{$key}.document", Telescope::$hiddenResponseParameters);
        }
        $this->assertCount(10, DefenseRequestForms::memberKeys());
    }

    // ---- registros antigos ---------------------------------------------------------------

    public function test_v2_opens_asks_for_email_and_is_sent_after_completion(): void
    {
        $old = fn (string $name) => array_diff_key($this->external($name), ['email' => 1]);
        $data = $this->answers('masters_defense', [$old('T1'), $old('T2'), $old('T3')], [$old('S1'), $old('S2')]);
        $data['member_1']['lattes'] = 'https://orcid.org/'.self::ORCID;
        $v2 = DefenseRequest::create([
            'user_id' => $this->students['mestrado']->id, 'student_user_id' => $this->students['mestrado']->id, 'advisor_user_id' => $this->advisor->id,
            'type' => 'masters_defense', 'schema_version' => 2, 'status' => DefenseRequestStatus::AWAITING_ADVISOR, 'data' => $data + ['confirm_aware' => true],
        ]);
        $before = DB::table('defense_requests')->value('data');

        $this->actingAs($this->advisor)->getJson(self::URL)->assertOk()->assertJsonPath('data.0.answers.member_1.lattes', 'https://orcid.org/'.self::ORCID);
        $shown = $this->getJson(self::URL."/{$v2->id}")->assertOk()->assertJsonPath('data.schema_version', 2)->json('data.answers');
        $this->assertSame($before, DB::table('defense_requests')->value('data'));

        $this->putJson(self::URL."/{$v2->id}", ['version' => DefenseRequest::withTrashed()->find($v2->id)->version, 'type' => 'masters_defense', 'data' => $shown])->assertStatus(422)->assertJsonFragment(['field' => 'data.member_1.email']);

        // O wizard põe o orientador (antes implícito) como Titular 1 e pede os e-mails.
        $filled = fn (string $key) => ['email' => "{$key}@example.org"] + $shown[$key];
        $done = ['member_1' => $this->advisorMember(), 'member_2' => $filled('member_1'), 'member_3' => $filled('member_2'), 'member_4' => $filled('member_3'),
            'substitute_1' => $filled('substitute_1'), 'substitute_2' => $filled('substitute_2')] + $shown;
        $this->putJson(self::URL."/{$v2->id}", ['version' => DefenseRequest::withTrashed()->find($v2->id)->version, 'type' => 'masters_defense', 'data' => $done])->assertOk()
            ->assertJsonPath('data.schema_version', DefenseRequestForms::VERSION)->assertJsonPath('data.status', 'submitted')
            ->assertJsonPath('data.answers.member_2.lattes', 'https://orcid.org/'.self::ORCID);
    }
}
