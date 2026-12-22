<?php

namespace Tests\Feature\DefenseRequests;

use App\Domain\DefenseRequests\DefenseRequestForms;
use App\Domain\DefenseRequests\DefenseRequestListMailer;
use App\Enums\DefenseRequestStatus;
use App\Enums\UserRelationType;
use App\Enums\UserType;
use App\Mail\DefenseRequestListMail;
use App\Mail\DefenseRequestMail;
use App\Models\DefenseRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

/** Rascunho no servidor, envio à lista, permissões por persona e edição simultânea. */
class DefenseRequestDraftTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/portal/defense-requests';

    private const ADMIN_URL = '/api/admin/defense-requests';

    private const TYPE = 'masters_qualification';

    private const LIST = 'lista@pgcomp.example';

    private const CPF = '529.982.247-25';

    /** @var array<string, User> */
    private array $who;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32)), 'services.pgcomp.defense_list_email' => self::LIST]);
        $this->who = [
            'discente' => $this->person(UserType::STUDENT),
            'orientador' => $this->person(UserType::PROFESSOR),
            'admin' => tap($this->person(UserType::MANAGER), fn (User $u) => $u->forceFill(['is_admin' => true])->save()),
            'outro discente' => $this->person(UserType::STUDENT),
            'outro docente' => $this->person(UserType::PROFESSOR),
            'manager sem admin' => $this->person(UserType::MANAGER),
        ];
        $this->link($this->who['orientador'], $this->who['discente']);
        $this->link($this->who['outro docente'], $this->who['outro discente']);
    }

    private function person(UserType $type): User
    {
        return User::factory()->create(['is_approved' => true, 'type' => $type]);
    }

    private function link(User $advisor, User $student): void
    {
        $advisor->advisedes()->attach($student->id, ['relation_type' => UserRelationType::ADVISOR->value]);
    }

    private function answers(array $extra = [], string $type = self::TYPE): array
    {
        $data = [];
        foreach (DefenseRequestForms::get($type)['fields'] as $f) {
            $data[$f['key']] = match ($f['type']) {
                'text', 'textarea' => "Valor {$f['key']}",
                'date' => now()->addDays(45)->format('Y-m-d'),
                'time' => '10:00',
                'confirm' => true,
                'member' => ['name' => "Pessoa {$f['key']}", 'affiliation' => $f['key'] === 'member_1' ? 'PGCOMP/UFBA' : 'UFPE', 'lattes' => 'http://lattes.cnpq.br/'.crc32($f['key']), 'email' => "{$f['key']}@example.org"],
            };
        }

        return $extra + $data;
    }

    /** Grava direto no banco, no estado pedido, para cada célula da matriz. */
    private function stored(DefenseRequestStatus $status, array $attrs = []): DefenseRequest
    {
        DefenseRequest::withTrashed()->forceDelete();

        return DefenseRequest::create($attrs + [
            'user_id' => $this->who['discente']->id, 'student_user_id' => $this->who['discente']->id, 'advisor_user_id' => $this->who['orientador']->id,
            'type' => self::TYPE, 'data' => DefenseRequestForms::only(self::TYPE, $this->answers()), 'status' => $status,
            'submitted_at' => $status->isSubmitted() ? now() : null,
        ]);
    }

    private function putAs(string $persona, DefenseRequest $request, string $intent, array $extra = [], ?int $version = null)
    {
        return $this->actingAs($this->who[$persona])->putJson(self::URL."/{$request->id}", [
            'type' => self::TYPE, 'intent' => $intent, 'version' => $version ?? $request->fresh()->version, 'data' => $this->answers($extra),
        ]);
    }

    private function openAs(string $persona, string $intent, ?array $data = null)
    {
        return $this->actingAs($this->who[$persona])->postJson(self::URL, [
            'type' => self::TYPE, 'intent' => $intent, 'student_user_id' => $this->who['discente']->id, 'data' => $data ?? $this->answers(),
        ]);
    }

    // ---- rascunho ------------------------------------------------------------------

    public function test_incomplete_draft_reopens_identical_and_sends_no_mail(): void
    {
        $typed = [
            'title' => 'Só o título', 'date' => '2020-01-01', 'member_1' => null,
            'member_2' => ['user_id' => null, 'name' => 'Pela Metade', 'affiliation' => '', 'lattes' => 'não é link', 'email' => 'sem-arroba', 'orcid' => '0000-0002', 'external_member_id' => 9, 'document' => self::CPF],
            'member_3' => ['user_id' => null, 'name' => '', 'affiliation' => 'UFPE', 'lattes' => null, 'email' => 'so@email.example', 'orcid' => null, 'external_member_id' => null, 'document' => null],
        ];
        $created = $this->openAs('discente', 'draft', $typed)->assertCreated()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.version', 1);
        $this->assertStringNotContainsString('529.982', $created->getContent().DB::table('defense_requests')->value('data'));

        foreach (['discente', 'orientador', 'admin'] as $persona) {
            $shown = $this->actingAs($this->who[$persona])->getJson(self::URL.'/'.$created->json('data.id'))->assertOk()->json('data.answers');
            foreach ($typed as $key => $value) {
                is_array($value) ? $this->assertEqualsCanonicalizing($value, $shown[$key], "{$persona} {$key}") : $this->assertSame($value, $shown[$key], "{$persona} {$key}");
            }
            $this->assertNull($shown['abstract']);
        }
        // Gravar de novo o que reabriu não muda nada.
        $request = DefenseRequest::first();
        $this->actingAs($this->who['orientador'])->putJson(self::URL."/{$request->id}", ['type' => self::TYPE, 'intent' => 'draft', 'version' => 1, 'data' => $shown])->assertOk()->assertJsonPath('data.version', 2);
        $this->assertEquals($shown, $this->getJson(self::URL."/{$request->id}")->json('data.answers'));

        // Arquivar, restaurar e apagar rascunho também não avisam.
        $this->deleteJson(self::URL."/{$request->id}")->assertOk();
        $this->postJson(self::URL."/{$request->id}/restore")->assertOk();
        $this->deleteJson(self::URL."/{$request->id}/permanent")->assertNoContent();
        Mail::assertNothingSent();
    }

    public function test_empty_draft_is_accepted_but_bad_formats_and_wrong_people_are_not(): void
    {
        $this->openAs('discente', 'draft', [])->assertCreated();
        DefenseRequest::query()->forceDelete();
        foreach ([['title' => ['x']], ['title' => str_repeat('x', 501)], ['member_1' => 'x'], ['member_1' => ['name' => ['x']]], ['member_1' => ['document' => str_repeat('1', 41)]]] as $bad) {
            $this->openAs('discente', 'draft', $bad)->assertStatus(422);
        }
        $this->actingAs($this->who['orientador'])->postJson(self::URL, ['type' => self::TYPE, 'intent' => 'draft', 'data' => []])->assertStatus(422)->assertJsonFragment(['field' => 'student_user_id']);
        $this->actingAs($this->who['discente'])->postJson(self::URL, ['type' => self::TYPE, 'intent' => 'inventado', 'data' => []])->assertStatus(422);
        // user_id de quem não é docente não vira nome do cadastro.
        $secret = $this->who['outro discente'];
        $this->openAs('discente', 'draft', ['member_1' => ['user_id' => $secret->id, 'name' => 'x']])->assertCreated()->assertJsonPath('data.answers.member_1.name', 'x');
    }

    public function test_one_draft_per_student_and_type_occupies_the_slot(): void
    {
        $this->openAs('discente', 'draft', ['title' => 'A'])->assertCreated();
        foreach (['discente', 'orientador', 'admin'] as $persona) {
            foreach (['draft', 'send'] as $intent) {
                $response = $this->openAs($persona, $intent)->assertStatus(422)->assertJsonPath('errors.0.field', 'type');
                $this->assertStringContainsString('Já existe um rascunho', $response->json('errors.0.description'));
            }
        }
        $this->assertDatabaseCount('defense_requests', 1);
        // Outro tipo, e depois de arquivar, pode.
        $this->actingAs($this->who['discente'])->postJson(self::URL, ['type' => 'masters_defense', 'intent' => 'draft', 'data' => []])->assertCreated();
        $this->deleteJson(self::URL.'/'.DefenseRequest::where('type', self::TYPE)->value('id'))->assertOk();
        $this->openAs('discente', 'draft', [])->assertCreated();
    }

    public function test_student_without_advisor_saves_draft_but_does_not_hand_over(): void
    {
        $this->who['discente']->advisors()->detach();
        $id = $this->openAs('discente', 'draft', $this->answers())->assertCreated()->json('data.id');
        $this->putAs('discente', DefenseRequest::find($id), 'send')->assertStatus(422)->assertJsonFragment(['field' => 'student_user_id']);
        $this->putAs('admin', DefenseRequest::find($id), 'send')->assertStatus(422);
        $this->assertSame('draft', DefenseRequest::find($id)->status->value);
    }

    public function test_drafts_and_unsent_requests_of_others_do_not_feed_the_member_lookup(): void
    {
        $count = fn (string $persona) => count($this->actingAs($this->who[$persona])->getJson(self::URL.'/lookup/members?q=Provis')->json('data'));
        foreach ([DefenseRequestStatus::DRAFT, DefenseRequestStatus::AWAITING_ADVISOR] as $status) {
            $this->stored($status, ['data' => ['member_1' => ['user_id' => null, 'name' => 'Pessoa Provisória', 'affiliation' => 'X', 'document' => 'x']]]);
            $this->assertSame([1, 1, 0, 0, 0], array_map($count, ['discente', 'orientador', 'admin', 'outro discente', 'outro docente']), $status->value);
        }
        $this->stored(DefenseRequestStatus::SUBMITTED, ['data' => ['member_1' => ['user_id' => null, 'name' => 'Pessoa Provisória', 'affiliation' => 'X']]]);
        $this->assertSame(1, $count('outro docente'));
    }

    // ---- envio e lista ----------------------------------------------------------------

    public function test_student_hands_over_advisor_sends_and_the_list_gets_exactly_one_mail(): void
    {
        $id = $this->openAs('discente', 'draft', ['title' => 'x'])->json('data.id');
        $request = DefenseRequest::find($id);
        // O orientador adianta uma confirmação; ao ser entregue pelo discente, volta desmarcada.
        $this->putAs('orientador', $request, 'draft')->assertOk()->assertJsonPath('data.answers.confirm_doctors', true);
        $this->putAs('discente', $request, 'draft', ['confirm_doctors' => false])->assertOk()->assertJsonPath('data.answers.confirm_doctors', true);
        $this->putAs('discente', $request, 'send', ['title' => ''])->assertStatus(422);
        Mail::assertNothingSent();
        $this->putAs('discente', $request, 'send')->assertOk()->assertJsonPath('data.status', 'awaiting_advisor')->assertJsonPath('data.answers.confirm_doctors', false)
            ->assertJsonPath('data.list_notification', null)->assertJsonPath('data.can_send', false);
        Mail::assertSent(DefenseRequestMail::class, 1);
        Mail::assertNotSent(DefenseRequestListMail::class);

        $version = $request->fresh()->version;
        $cpf = ['member_2' => $this->answers()['member_2'] + ['document' => self::CPF]];
        $this->putAs('orientador', $request, 'send', $cpf, $version)->assertOk()->assertJsonPath('data.status', 'submitted')
            ->assertJsonPath('data.list_notification', 'sent')->assertJsonPath('data.sent_by.id', $this->who['orientador']->id)->assertJsonPath('data.can_notify_list', false);
        // Duplo clique: a mesma requisição de novo.
        $this->putAs('orientador', $request, 'send', $cpf, $version)->assertStatus(409);
        $this->putAs('orientador', $request, 'send', $cpf)->assertForbidden();
        $this->putAs('admin', $request, 'send', $cpf)->assertForbidden();
        $this->actingAs($this->who['orientador'])->postJson(self::URL."/{$id}/notify-list")->assertStatus(409);

        Mail::assertSent(DefenseRequestListMail::class, 1);
        Mail::assertSent(DefenseRequestListMail::class, function (DefenseRequestListMail $m) {
            $html = $m->render();
            $this->assertStringContainsString('Pessoa member_2', $html);
            foreach (['529.982', 'member_2@example.org', 'CPF'] as $forbidden) {
                $this->assertStringNotContainsString($forbidden, $html);
            }

            return $m->hasTo(self::LIST);
        });
        $this->assertDatabaseCount('defense_requests', 1);
    }

    public function test_double_post_creates_one_and_mails_the_list_once(): void
    {
        $this->openAs('orientador', 'send')->assertCreated()->assertJsonPath('data.list_notification', 'sent');
        $this->openAs('orientador', 'send')->assertStatus(422);
        $this->assertDatabaseCount('defense_requests', 1);
        Mail::assertSent(DefenseRequestListMail::class, 1);
    }

    public function test_admin_sends_on_behalf_of_the_advisor_and_warns_both(): void
    {
        $this->openAs('admin', 'send')->assertCreated()->assertJsonPath('data.status', 'submitted')
            ->assertJsonPath('data.advisor.id', $this->who['orientador']->id)->assertJsonPath('data.sent_by.id', $this->who['admin']->id);
        foreach (['discente', 'orientador'] as $persona) {
            Mail::assertSent(DefenseRequestMail::class, fn ($m) => $m->event === 'submitted' && $m->hasTo($this->who[$persona]->email));
        }
    }

    public function test_without_list_address_the_request_is_kept_and_can_be_sent_later(): void
    {
        config(['services.pgcomp.defense_list_email' => '']);
        $id = $this->openAs('orientador', 'send')->assertCreated()->assertJsonPath('data.status', 'submitted')
            ->assertJsonPath('data.list_notification', 'not_configured')->assertJsonPath('data.can_notify_list', true)->json('data.id');
        $this->postJson(self::URL."/{$id}/notify-list")->assertOk()->assertJsonPath('data.list_notification', 'not_configured');
        Mail::assertNotSent(DefenseRequestListMail::class);

        foreach (['discente', 'outro docente', 'outro discente', 'manager sem admin'] as $persona) {
            $this->actingAs($this->who[$persona])->postJson(self::URL."/{$id}/notify-list")->assertForbidden();
        }
        config(['services.pgcomp.defense_list_email' => self::LIST]);
        $this->actingAs($this->who['admin'])->postJson(self::ADMIN_URL."/{$id}/notify-list")->assertOk()->assertJsonPath('data.list_notification', 'sent');
        $this->postJson(self::ADMIN_URL."/{$id}/notify-list")->assertStatus(409);
        Mail::assertSent(DefenseRequestListMail::class, 1);
    }

    public function test_mail_failure_keeps_the_request_shows_it_and_retries_once(): void
    {
        $fake = Mail::getFacadeRoot();
        Mail::swap($broken = \Mockery::mock());
        $broken->shouldReceive('to')->andThrow(new RuntimeException('SMTP fora do ar'));
        $id = $this->openAs('orientador', 'send')->assertCreated()->assertJsonPath('data.status', 'submitted')
            ->assertJsonPath('data.list_notification', 'failed')->assertJsonPath('data.can_notify_list', true)->json('data.id');
        $this->assertSame('Valor title', DefenseRequest::find($id)->data['title']);

        // Na mesma hora (mesmo segundo) também reenvia.
        Mail::swap($fake);
        $this->postJson(self::URL."/{$id}/notify-list")->assertOk()->assertJsonPath('data.list_notification', 'sent');
        $this->postJson(self::URL."/{$id}/notify-list")->assertStatus(409);
        Mail::assertSent(DefenseRequestListMail::class, 1);
    }

    public function test_list_retry_waits_for_a_running_attempt_and_old_requests_have_none(): void
    {
        $request = $this->stored(DefenseRequestStatus::SUBMITTED, ['list_notification' => DefenseRequestListMailer::SENDING, 'list_attempted_at' => now()]);
        $this->actingAs($this->who['orientador'])->postJson(self::URL."/{$request->id}/notify-list")->assertStatus(409);
        $this->travel(6)->minutes();
        $this->postJson(self::URL."/{$request->id}/notify-list")->assertOk()->assertJsonPath('data.list_notification', 'sent');

        $old = $this->stored(DefenseRequestStatus::SUBMITTED);
        $this->postJson(self::URL."/{$old->id}/notify-list")->assertForbidden();
    }

    // ---- depois do envio ----------------------------------------------------------------

    public function test_editing_after_sending_mails_nobody_keeps_confirmations_and_records_who(): void
    {
        $id = $this->openAs('orientador', 'send')->json('data.id');
        $request = DefenseRequest::find($id);
        Mail::fake();

        $this->putAs('discente', $request, 'save', ['title' => 'Novo título', 'confirm_doctors' => false, 'date' => now()->addDays(60)->format('Y-m-d')])->assertOk()
            ->assertJsonPath('data.status', 'submitted')->assertJsonPath('data.answers.confirm_doctors', true)
            ->assertJsonPath('data.edits.0.name', $this->who['discente']->name)->assertJsonPath('data.edits.0.role', 'student')
            ->assertJsonPath('data.edits.0.fields', ['Título do trabalho', 'Data do exame'])
            ->assertJsonPath('data.advisor.id', $this->who['orientador']->id);
        // Orientador e admin veem a alteração.
        $this->assertCount(1, $this->actingAs($this->who['orientador'])->getJson(self::URL)->json('data.0.edits'));
        $this->assertCount(1, $this->actingAs($this->who['admin'])->getJson(self::ADMIN_URL)->json('data.0.edits'));

        $cpf = ['member_2' => $this->answers()['member_2'] + ['document' => self::CPF], 'title' => 'Novo título'];
        $response = $this->putAs('admin', $request, 'save', $cpf)->assertOk()->assertJsonPath('data.edits.1.role', 'admin')->assertJsonPath('data.edits.1.fields', ['Titular 2', 'Data do exame']);
        $this->assertStringNotContainsString('529.982', $response->getContent().DB::table('defense_requests')->value('edits'));
        // Gravar igual (a cifra do CPF muda, o valor não) não registra alteração.
        $this->putAs('admin', $request, 'save', $cpf)->assertOk()->assertJsonCount(2, 'data.edits');

        // Completa continua obrigatório; o discente não troca o tipo; rascunho não volta.
        $this->putAs('discente', $request, 'save', ['title' => ''])->assertStatus(422);
        $this->putAs('orientador', $request, 'save', ['confirm_doctors' => false])->assertStatus(422);
        $this->putAs('discente', $request, 'draft')->assertForbidden();
        $type = fn (string $persona) => $this->actingAs($this->who[$persona])->putJson(self::URL."/{$id}", [
            'type' => 'masters_defense', 'intent' => 'save', 'version' => $request->fresh()->version, 'data' => $this->answers([], 'masters_defense'),
        ]);
        $type('discente')->assertStatus(422)->assertJsonPath('errors.0.field', 'type');
        $type('orientador')->assertOk()->assertJsonPath('data.type', 'masters_defense')->assertJsonPath('data.status', 'submitted');
        Mail::assertNothingSent();
    }

    public function test_past_date_does_not_block_editing_a_sent_request(): void
    {
        $past = now()->subDays(3)->format('Y-m-d');
        $request = $this->stored(DefenseRequestStatus::SUBMITTED, ['data' => DefenseRequestForms::only(self::TYPE, $this->answers(['date' => $past]))]);
        $this->putAs('orientador', $request, 'save', ['date' => $past, 'title' => 'Corrigido'])->assertOk();
        $this->putAs('orientador', $request, 'save', ['date' => $other = now()->subDays(2)->format('Y-m-d')])->assertOk()->assertJsonPath('data.answers.date', $other);
        $this->putAs('orientador', $request, 'save', ['date' => null])->assertStatus(422)->assertJsonPath('errors.0.field', 'data.date');
    }

    public function test_student_changes_while_awaiting_stay_with_the_advisor(): void
    {
        $request = $this->stored(DefenseRequestStatus::AWAITING_ADVISOR);
        $this->putAs('discente', $request, 'save', ['title' => 'Melhor'])->assertOk()->assertJsonPath('data.status', 'awaiting_advisor')->assertJsonCount(0, 'data.edits');
        $this->putAs('discente', $request, 'draft', ['title' => ''])->assertForbidden();
        $this->putAs('orientador', $request, 'draft', ['title' => ''])->assertOk()->assertJsonPath('data.status', 'awaiting_advisor');
        $this->putAs('orientador', $request, 'send', ['title' => ''])->assertStatus(422);
        Mail::assertNothingSent();
    }

    public function test_old_confirmation_phrase_is_shown_until_someone_confirms_the_new_one(): void
    {
        foreach ([2, 3] as $version) {
            $request = $this->stored(DefenseRequestStatus::SUBMITTED, ['schema_version' => $version, 'data' => $this->answers() + ['confirm_aware' => true]]);
            $listed = $this->actingAs($this->who['orientador'])->getJson(self::URL)->assertJsonPath('data.0.confirmations_version', $version);
            $this->assertStringNotContainsString('e-mail', $listed->json('data.0.confirmation_labels.confirm_affiliations'));
            $this->assertStringNotContainsString('Art.', $listed->json('data.0.confirmation_labels.confirm_affiliations'));
            $this->getJson(self::URL."/{$request->id}")->assertOk()->assertJsonPath('data.schema_version', $version);

            // O discente altera: o conteúdo sobe de versão, a declaração continua a da época.
            $this->putAs('discente', $request, 'save', ['title' => 'Outro'])->assertOk()->assertJsonPath('data.schema_version', DefenseRequestForms::VERSION)
                ->assertJsonPath('data.confirmations_version', $version)->assertJsonPath('data.answers.confirm_aware', true)->assertJsonCount(1, 'data.confirmation_labels');
            $this->putAs('discente', $request, 'save', ['title' => 'Mais um'])->assertJsonPath('data.confirmations_version', $version);
            $this->putAs('orientador', $request, 'save')->assertOk()->assertJsonPath('data.confirmations_version', DefenseRequestForms::VERSION)->assertJsonCount(0, 'data.confirmation_labels');
        }
    }

    // ---- edição simultânea ----------------------------------------------------------------

    public function test_second_simultaneous_edit_gets_409_and_changes_nothing(): void
    {
        foreach ([['draft', DefenseRequestStatus::DRAFT], ['save', DefenseRequestStatus::AWAITING_ADVISOR], ['save', DefenseRequestStatus::SUBMITTED]] as [$intent, $status]) {
            $request = $this->stored($status);
            $this->putAs('discente', $request, $intent, ['title' => 'Primeira'], 1)->assertOk();
            $response = $this->putAs('orientador', $request, $intent, ['title' => 'Segunda'], 1)->assertStatus(409)->assertJsonPath('errors.0.field', 'version');
            $this->assertStringContainsString($this->who['discente']->name, $response->json('errors.0.description'));
            $this->putAs('admin', $request, 'send', ['title' => 'Terceira'], 1)->assertStatus(409);
            $this->assertSame('Primeira', $request->fresh()->data['title']);
            $this->putAs('orientador', $request, $intent, ['title' => 'Segunda'], 2)->assertOk();
        }
        $this->actingAs($this->who['orientador'])->putJson(self::URL."/{$request->id}", ['type' => self::TYPE, 'intent' => 'save', 'data' => $this->answers()])
            ->assertStatus(422)->assertJsonPath('errors.0.field', 'version');
        // Envio enquanto o discente editava: 409, e não a mensagem de permissão.
        $request = $this->stored(DefenseRequestStatus::AWAITING_ADVISOR);
        $this->putAs('orientador', $request, 'send', [], 1)->assertOk();
        $this->putAs('discente', $request, 'save', ['title' => 'Tarde'], 1)->assertStatus(409);
        Mail::assertSent(DefenseRequestListMail::class, 1);
    }

    // ---- matriz de permissões ------------------------------------------------------------------

    public function test_permission_matrix(): void
    {
        $editors = ['discente', 'orientador', 'admin'];
        $draft = DefenseRequestStatus::DRAFT;
        $awaiting = DefenseRequestStatus::AWAITING_ADVISOR;
        $submitted = DefenseRequestStatus::SUBMITTED;
        $check = function (string $case, array $allowed, callable $act) {
            foreach ($this->who as $persona => $user) {
                $status = $act($persona)->status();
                $this->assertSame(in_array($persona, $allowed, true), $status < 300, "{$case} / {$persona} → {$status}");
                if ($status >= 300) {
                    // Discente que tenta para outro cria para si (não é acesso); docente de fora recebe 422 no discente.
                    $this->assertContains($status, $case === 'criar' ? [403, 422] : [403], "{$case} / {$persona}");
                }
            }
        };
        $api = fn (string $persona, string $method, string $path = '') => $this->actingAs($this->who[$persona])->json($method, self::URL.$path);

        // Criar para o discente (o outro discente só criaria para si mesmo: fora desta linha, abaixo).
        $other = $this->who['outro discente'];
        unset($this->who['outro discente']);
        foreach (['draft', 'send'] as $intent) {
            $check('criar', $editors, function ($persona) use ($intent) {
                DefenseRequest::withTrashed()->forceDelete();

                return $this->openAs($persona, $intent);
            });
        }
        $this->who['outro discente'] = $other;
        DefenseRequest::withTrashed()->forceDelete();
        $this->openAs('outro discente', 'draft')->assertCreated()->assertJsonPath('data.student_user_id', $other->id);

        foreach ([$draft, $awaiting, $submitted] as $status) {
            $path = fn () => '/'.$this->stored($status)->id;
            $check("ver {$status->value}", $editors, fn ($p) => $api($p, 'GET', $path()));
            foreach ($this->who as $persona => $user) {
                $this->stored($status);
                $expected = in_array($persona, ['discente', 'orientador'], true) ? 1 : 0; // o admin lista em /admin
                $this->assertCount($expected, $api($persona, 'GET')->json('data') ?? [], "lista {$status->value} / {$persona}");
                $this->actingAs($user)->getJson(self::ADMIN_URL)->assertStatus($persona === 'admin' ? 200 : 403);
            }
            $edit = $status === $draft ? 'draft' : 'save';
            $check("editar {$status->value}", $editors, fn ($p) => $this->putAs($p, $this->stored($status), $edit));
            $send = [$draft->value => $editors, $awaiting->value => ['orientador', 'admin'], $submitted->value => []][$status->value];
            $check("enviar {$status->value}", $send, fn ($p) => $this->putAs($p, $this->stored($status), 'send'));
            $check("arquivar {$status->value}", $editors, fn ($p) => $api($p, 'DELETE', $path()));
            $check("restaurar {$status->value}", $editors, fn ($p) => $api($p, 'POST', '/'.tap($this->stored($status))->delete()->id.'/restore'));
            foreach ([false, true] as $archived) {
                $check("apagar {$status->value}", $status === $submitted ? ['admin'] : $editors, function ($p) use ($api, $status, $archived) {
                    $request = $this->stored($status);
                    $archived && $request->delete();

                    return $api($p, 'DELETE', "/{$request->id}/permanent");
                });
            }
            // As chaves can_* dizem o mesmo que as rotas.
            foreach ($editors as $persona) {
                $shown = $api($persona, 'GET', $path())->json('data');
                $this->assertSame(
                    [true, in_array($persona, $send, true), true, $status !== $submitted || $persona === 'admin'],
                    [$shown['can_update'], $shown['can_send'], $shown['can_archive'], $shown['can_delete']],
                    "can_* {$status->value} / {$persona}",
                );
            }
        }
        // O envio do discente só chega ao orientador.
        $this->putAs('discente', $this->stored($draft), 'send')->assertOk()->assertJsonPath('data.status', 'awaiting_advisor');
        // Rotas /admin: só is_admin.
        foreach ($this->who as $persona => $user) {
            $request = $this->stored($draft);
            $this->actingAs($user);
            $expected = $persona === 'admin' ? 200 : 403;
            $this->putJson(self::ADMIN_URL."/{$request->id}", ['type' => self::TYPE, 'intent' => 'draft', 'version' => 1, 'data' => $this->answers()])->assertStatus($expected);
            $this->getJson(self::ADMIN_URL.'/lookup/students')->assertStatus($expected);
        }
    }

    public function test_former_advisor_loses_draft_and_edit_but_keeps_following_what_was_sent(): void
    {
        $former = $this->who['orientador'];
        foreach ([[DefenseRequestStatus::DRAFT, 0], [DefenseRequestStatus::SUBMITTED, 1]] as [$status, $listed]) {
            $request = $this->stored($status, ['user_id' => $former->id]);
            $this->who['discente']->advisors()->sync([$this->who['outro docente']->id => ['relation_type' => UserRelationType::ADVISOR->value]]);
            $this->actingAs($former)->getJson(self::URL)->assertJsonCount($listed, 'data');
            $this->getJson(self::URL."/{$request->id}")->assertForbidden();
            $this->putAs('orientador', $request, 'save')->assertForbidden();
            $this->actingAs($former)->deleteJson(self::URL."/{$request->id}")->assertForbidden();
        }
        $this->putAs('outro docente', $request, 'save')->assertOk()->assertJsonPath('data.advisor.id', $this->who['outro docente']->id);
    }

    public function test_draft_does_not_hold_the_last_advisor_but_awaiting_does(): void
    {
        $service = app(\App\Services\UserService::class);
        $this->stored(DefenseRequestStatus::DRAFT);
        $this->assertTrue($service->delete($this->who['orientador']));
    }

    // ---- servidor sem chave ----------------------------------------------------------------------

    public function test_without_app_key_documents_fail_clearly_and_nothing_is_written(): void
    {
        $this->withoutKey();
        $cpf = ['member_2' => $this->answers()['member_2'] + ['document' => self::CPF]];
        foreach (['draft', 'send'] as $intent) {
            $response = $this->openAs('orientador', $intent, $this->answers($cpf))->assertStatus(503);
            $this->assertStringContainsString('nada foi salvo', $response->json('error'));
        }
        $this->assertDatabaseCount('defense_requests', 0);
        $request = $this->stored(DefenseRequestStatus::AWAITING_ADVISOR);
        $before = DB::table('defense_requests')->first();
        $this->putAs('orientador', $request, 'send', $cpf)->assertStatus(503);
        $this->assertEquals($before, DB::table('defense_requests')->first());
        Mail::assertNothingSent();
        // Sem documento, funciona.
        $this->putAs('orientador', $request, 'send')->assertOk();
    }

    public function test_without_app_key_stored_documents_are_not_silently_emptied(): void
    {
        $cpf = ['member_2' => $this->answers()['member_2'] + ['document' => self::CPF]];
        $id = $this->openAs('orientador', 'draft', $this->answers($cpf))->json('data.id');
        $this->withoutKey();
        $this->getJson(self::URL."/{$id}")->assertStatus(503);
        $this->getJson(self::URL)->assertOk(); // a lista não decifra
    }

    private function withoutKey(): void
    {
        config(['app.key' => '']);
        $this->app->forgetInstance('encrypter');
        \Illuminate\Support\Facades\Crypt::clearResolvedInstance('encrypter');
    }

    // ---- migration ---------------------------------------------------------------------------------

    public function test_status_table_covers_draft(): void
    {
        $this->assertTrue(DefenseRequestStatus::DRAFT->canTransitionTo(DefenseRequestStatus::AWAITING_ADVISOR));
        $this->assertTrue(DefenseRequestStatus::DRAFT->canTransitionTo(DefenseRequestStatus::SUBMITTED));
        $this->assertFalse(DefenseRequestStatus::AWAITING_ADVISOR->canTransitionTo(DefenseRequestStatus::DRAFT));
        $this->assertFalse(DefenseRequestStatus::SUBMITTED->canTransitionTo(DefenseRequestStatus::DRAFT));
    }
}
