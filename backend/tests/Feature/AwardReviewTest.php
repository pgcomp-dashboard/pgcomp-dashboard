<?php

namespace Tests\Feature;

use App\Enums\UserRelationType;
use App\Models\AwardCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\BuildsLattesAwardsXml;
use Tests\TestCase;

/**
 * Revisão do prêmio a revisar (docs/spec-premios-lattes.md, RF-15, RF-16 e RF-17):
 * confirmar, descartar, sair e "É este prêmio?". Verifica pela API.
 */
class AwardReviewTest extends TestCase
{
    use BuildsLattesAwardsXml;
    use RefreshDatabase;

    private User $ana;

    private User $carla;

    private User $bruno;

    private int $category;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        $this->ana = User::factory()->create(['name' => 'Ana Souza', 'type' => 'student', 'is_approved' => true]);
        $this->carla = User::factory()->create(['name' => 'Carla Mendes', 'type' => 'professor', 'is_approved' => true]);
        $this->bruno = User::factory()->create(['name' => 'Bruno Lima', 'type' => 'professor', 'is_approved' => true]);
        $this->category = AwardCategory::firstOrCreate(['name' => 'Best paper'])->id;
    }

    private function upload(User $as, array $items): TestResponse
    {
        $ids = [$this->ana->id => '1111111111111111', $this->carla->id => '2222222222222222', $this->bruno->id => '3333333333333333'];

        return $this->actingAs($as)->post('/api/portal/lattes-update', [
            'file' => UploadedFile::fake()->createWithContent('curriculo.xml', $this->lattesXml($items, $ids[$as->id], $as->name)),
        ], ['Accept' => 'application/json'])->assertCreated();
    }

    /** Ana envia o Lattes com um item que não casa: devolve o id do prêmio a revisar. */
    private function anaToReview(string $title = 'Menção Honrosa no CTD', int $year = 2024): int
    {
        $this->upload($this->ana, [$this->lattesItem($title, $year)]);

        return collect($this->myAwards($this->ana))->firstWhere('title', $title)['id'];
    }

    private function myAwards(User $user): array
    {
        return $this->actingAs($user)->getJson('/api/portal/awards')->assertOk()->json('data');
    }

    private function myAwardIds(User $user): array
    {
        return array_column($this->myAwards($user), 'id');
    }

    private function adminAwardIds(): array
    {
        return array_column($this->actingAs($this->admin())->getJson('/api/admin/awards')->assertOk()->json('data'), 'id');
    }

    private function publicIds(): array
    {
        return array_column($this->getJson('/api/public/awards')->assertOk()->json('data'), 'id');
    }

    private function link(User $user): array
    {
        return ['user_id' => $user->id, 'name' => $user->name, 'recipient_type' => $user->type->value];
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Menção Honrosa no CTD',
            'winners' => [$this->link($this->ana)],
            'year' => 2024,
            'scope' => 'national',
            'award_category_id' => $this->category,
            'description' => 'Menção honrosa no Concurso de Teses e Dissertações da SBC.',
        ], $overrides);
    }

    private function manualAward(User $as, array $overrides = []): int
    {
        return $this->actingAs($as)->postJson('/api/portal/awards', $this->payload($overrides + ['confirm_similar' => true]))
            ->assertCreated()->json('data.id');
    }

    private function admin(): User
    {
        return User::factory()->admin()->create(['type' => 'professor', 'is_approved' => true]);
    }

    private function advise(User $professor, User $student): void
    {
        $student->advisors()->attach($professor->id, ['relation_type' => UserRelationType::ADVISOR]);
    }

    // RF-15: confirmar

    public function test_ca73_involved_confirms_with_full_data_and_award_goes_public(): void
    {
        $id = $this->anaToReview();

        $this->actingAs($this->ana)->postJson("/api/portal/awards/{$id}", $this->payload([
            'winners' => [$this->link($this->ana), $this->link($this->carla)],
        ]))
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.missing_fields', [])
            ->assertJsonPath('data.category_id', $this->category)
            ->assertJsonPath('data.scope', 'national');

        $this->assertContains($id, $this->publicIds());
        $this->assertContains($id, $this->myAwardIds($this->carla));
    }

    public function test_ca73_coordination_confirms_award_to_review(): void
    {
        $id = $this->anaToReview();

        $this->actingAs($this->admin())->postJson("/api/admin/awards/{$id}", $this->payload())
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed');

        $this->assertContains($id, $this->publicIds());
    }

    public function test_ca74_confirming_without_category_or_scope_is_refused_and_award_stays_to_review(): void
    {
        $id = $this->anaToReview();

        $this->actingAs($this->ana)->postJson("/api/portal/awards/{$id}", $this->payload(['award_category_id' => null]))
            ->assertUnprocessable()->assertJsonPath('errors.0.field', 'award_category_id');
        $this->actingAs($this->ana)->postJson("/api/portal/awards/{$id}", $this->payload(['scope' => null]))
            ->assertUnprocessable()->assertJsonPath('errors.0.field', 'scope');

        $award = collect($this->myAwards($this->ana))->firstWhere('id', $id);
        $this->assertSame('to_review', $award['status']);
        $this->assertNotContains($id, $this->publicIds());
    }

    public function test_ca75_confirming_a_duplicate_or_partial_duplicate_follows_rf02(): void
    {
        $existing = $this->manualAward($this->carla, ['winners' => [$this->link($this->ana), $this->link($this->carla)]]);
        $id = $this->anaToReview('Prêmio CTD', 2024);

        // Duplicata: mesmo nome, categoria, ano, concedente (nenhum) e premiados.
        $this->actingAs($this->ana)->postJson("/api/portal/awards/{$id}", $this->payload([
            'grantor_id' => null,
            'winners' => [$this->link($this->ana), $this->link($this->carla)],
        ]))->assertStatus(409)->assertJsonPath('duplicate_of', $existing);
        $this->assertSame('to_review', collect($this->myAwards($this->ana))->firstWhere('id', $id)['status']);

        // Duplicata parcial: mesma categoria e ano, Ana em comum.
        $partial = $this->payload(['title' => 'Melhor dissertação', 'winners' => [$this->link($this->ana)]]);
        $this->actingAs($this->ana)->postJson("/api/portal/awards/{$id}", $partial)
            ->assertStatus(409)->assertJsonPath('similar.0.id', $existing);
        $this->actingAs($this->ana)->postJson("/api/portal/awards/{$id}", [...$partial, 'confirm_similar' => true])
            ->assertOk()->assertJsonPath('data.status', 'confirmed');
    }

    public function test_ca76_non_admin_confirming_must_stay_among_linked_winners_and_may_add_others(): void
    {
        $id = $this->anaToReview();

        $this->actingAs($this->ana)->postJson("/api/portal/awards/{$id}", $this->payload(['winners' => [$this->link($this->carla)]]))
            ->assertUnprocessable()->assertJsonPath('errors.0.field', 'winners');

        $this->actingAs($this->ana)->postJson("/api/portal/awards/{$id}", $this->payload(['winners' => [
            $this->link($this->ana),
            $this->link($this->carla),
            ['name' => 'Pedro Alves', 'recipient_type' => 'student'],
        ]]))->assertOk()->assertJsonCount(3, 'data.winners');
    }

    public function test_ca77_non_involved_cannot_confirm(): void
    {
        $id = $this->anaToReview();

        $this->actingAs($this->bruno)->postJson("/api/portal/awards/{$id}", $this->payload([
            'winners' => [$this->link($this->bruno)],
        ]))->assertForbidden()->assertJsonStructure(['errors' => [['description']]]);

        $this->assertSame('to_review', collect($this->myAwards($this->ana))->firstWhere('id', $id)['status']);
    }

    public function test_ca78_confirmed_award_never_goes_back_to_review_on_lattes_resend(): void
    {
        $id = $this->anaToReview();
        $this->actingAs($this->ana)->postJson("/api/portal/awards/{$id}", $this->payload())->assertOk();

        $this->upload($this->ana, [$this->lattesItem('Menção Honrosa no CTD', 2024)])
            ->assertJsonPath('awards_summary.already_existing', 1)
            ->assertJsonPath('awards_summary.created_to_review', 0);

        $awards = $this->myAwards($this->ana);
        $this->assertCount(1, $awards);
        $this->assertSame('confirmed', $awards[0]['status']);
    }

    // RF-16: descartar e sair

    public function test_ca79_submitter_discards_and_items_of_everyone_imported_do_not_come_back(): void
    {
        $id = $this->anaToReview();
        // Carla traz o mesmo item no Lattes dela e é acrescentada ao prêmio a revisar.
        $this->upload($this->carla, [$this->lattesItem('Menção Honrosa no CTD', 2024)])
            ->assertJsonPath('awards_summary.added', 1);

        $this->actingAs($this->ana)->postJson("/api/portal/awards/{$id}/discard")->assertNoContent();

        $this->assertSame([], $this->myAwards($this->ana));
        $this->assertSame([], $this->myAwards($this->carla));
        $this->assertNotContains($id, $this->adminAwardIds());

        $this->upload($this->ana, [$this->lattesItem('Menção Honrosa no CTD', 2024)])
            ->assertJsonPath('awards_summary.already_existing', 1)
            ->assertJsonPath('awards_summary.created_to_review', 0);
        $this->upload($this->carla, [$this->lattesItem('Menção Honrosa no CTD', 2024)])
            ->assertJsonPath('awards_summary.already_existing', 1);
        $this->assertSame([], $this->myAwards($this->ana));
        $this->assertSame([], $this->myAwards($this->carla));
    }

    public function test_ca79_coordination_discards_award_to_review(): void
    {
        $id = $this->anaToReview();

        $this->actingAs($this->admin())->postJson("/api/admin/awards/{$id}/discard")->assertNoContent();

        $this->assertSame([], $this->myAwards($this->ana));
        $this->upload($this->ana, [$this->lattesItem('Menção Honrosa no CTD', 2024)])
            ->assertJsonPath('awards_summary.already_existing', 1);
        $this->assertSame([], $this->myAwards($this->ana));
    }

    public function test_ca80_linked_winner_who_is_not_submitter_and_non_involved_cannot_discard(): void
    {
        $id = $this->anaToReview();
        $this->upload($this->carla, [$this->lattesItem('Menção Honrosa no CTD', 2024)]);

        $this->actingAs($this->carla)->postJson("/api/portal/awards/{$id}/discard")
            ->assertForbidden()->assertJsonStructure(['errors' => [['description']]]);
        $this->actingAs($this->bruno)->postJson("/api/portal/awards/{$id}/discard")->assertForbidden();

        $this->assertContains($id, $this->myAwardIds($this->ana));
    }

    public function test_ca81_discarding_a_confirmed_award_is_refused(): void
    {
        $id = $this->manualAward($this->ana);

        $this->actingAs($this->ana)->postJson("/api/portal/awards/{$id}/discard")
            ->assertUnprocessable()->assertJsonPath('errors.0.field', 'award');
        $this->actingAs($this->admin())->postJson("/api/admin/awards/{$id}/discard")->assertUnprocessable();

        $this->assertContains($id, $this->publicIds());
    }

    public function test_ca82_winner_added_by_import_leaves_and_resend_does_not_put_them_back(): void
    {
        $confirmed = $this->manualAward($this->ana, ['title' => 'Prêmio Destaque']);
        $toReview = $this->anaToReview();
        $this->upload($this->carla, [
            $this->lattesItem('Prêmio Destaque', 2024),
            $this->lattesItem('Menção Honrosa no CTD', 2024),
        ])->assertJsonPath('awards_summary.added', 2);

        $this->actingAs($this->carla)->postJson("/api/portal/awards/{$confirmed}/leave")->assertNoContent();
        $this->actingAs($this->carla)->postJson("/api/portal/awards/{$toReview}/leave")->assertNoContent();
        $this->assertSame([], $this->myAwards($this->carla));

        $this->upload($this->carla, [
            $this->lattesItem('Prêmio Destaque', 2024),
            $this->lattesItem('Menção Honrosa no CTD', 2024),
        ])->assertJsonPath('awards_summary.already_existing', 2);
        $this->assertSame([], $this->myAwards($this->carla));
    }

    public function test_ca63_leaving_an_award_joined_by_registration_or_claim_keeps_the_later_lattes_from_relinking(): void
    {
        // Ana entra por cadastro de outra pessoa num prêmio e por reivindicação em outro, sem nunca ter enviado o Lattes.
        $registered = $this->manualAward($this->carla, ['title' => 'Prêmio Destaque', 'winners' => [$this->link($this->carla), $this->link($this->ana)]]);
        $claimed = $this->manualAward($this->carla, ['title' => 'Best Paper', 'winners' => [$this->link($this->carla), ['name' => 'Ana Souza', 'recipient_type' => 'student']]]);
        $winner = $this->actingAs($this->ana)->getJson('/api/portal/awards/claimable')->assertOk()->json('data.0.claimable_winner_id');
        $this->actingAs($this->ana)->postJson("/api/portal/awards/{$claimed}/winners/{$winner}/claim")->assertOk();

        $this->actingAs($this->ana)->postJson("/api/portal/awards/{$registered}/leave")->assertNoContent();
        $this->actingAs($this->ana)->postJson("/api/portal/awards/{$claimed}/leave")->assertNoContent();

        $this->upload($this->ana, [$this->lattesItem('Prêmio Destaque', 2024), $this->lattesItem('Best Paper', 2024)])
            ->assertJsonPath('awards_summary.already_existing', 2)
            ->assertJsonPath('awards_summary.linked', 0)
            ->assertJsonPath('awards_summary.created_to_review', 0);
        $this->assertSame([], $this->myAwards($this->ana));
    }

    public function test_ca63_leaving_holds_even_if_the_award_is_renamed_afterwards_to_the_lattes_name(): void
    {
        $id = $this->manualAward($this->carla, ['title' => 'Best Paper SBES', 'winners' => [$this->link($this->carla), $this->link($this->ana)]]);
        $this->actingAs($this->ana)->postJson("/api/portal/awards/{$id}/leave")->assertNoContent();
        $this->actingAs($this->carla)->postJson("/api/portal/awards/{$id}", $this->payload([
            'title' => 'Melhor artigo do SBES',
            'winners' => [$this->link($this->carla), ['name' => 'Ana Souza', 'recipient_type' => 'student']],
            'confirm_similar' => true,
        ]))->assertOk();

        $this->upload($this->ana, [$this->lattesItem('Melhor artigo do SBES', 2024)])
            ->assertJsonPath('awards_summary.already_existing', 1)
            ->assertJsonPath('awards_summary.linked', 0);
        $this->assertSame([], $this->myAwards($this->ana));
    }

    // RF-17: "É este prêmio?"

    public function test_ca83_candidates_are_same_year_awards_of_advisor_or_advisees(): void
    {
        $this->advise($this->carla, $this->ana);
        $advisorSameYear = $this->manualAward($this->carla, ['title' => 'Best Paper SBES', 'winners' => [$this->link($this->carla)]]);
        $this->manualAward($this->carla, ['title' => 'Best Paper SBRC', 'year' => 2023, 'winners' => [$this->link($this->carla)]]);
        $this->manualAward($this->bruno, ['title' => 'Prêmio Estranho', 'winners' => [$this->link($this->bruno)]]);
        $id = $this->anaToReview('Melhor artigo SBES', 2024);

        $this->actingAs($this->ana)->getJson("/api/portal/awards/{$id}/candidates")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $advisorSameYear)
            ->assertJsonPath('data.0.title', 'Best Paper SBES')
            ->assertJsonPath('data.0.year', 2024)
            ->assertJsonPath('data.0.category_name', 'Best paper')
            ->assertJsonPath('data.0.winners', [['name' => 'Carla Mendes', 'recipient_type' => 'professor']]);

        // O orientador vê os prêmios do orientando.
        $carlaToReview = (function () {
            $this->upload($this->carla, [$this->lattesItem('Outro nome do prêmio', 2024)]);

            return collect($this->myAwards($this->carla))->firstWhere('title', 'Outro nome do prêmio')['id'];
        })();
        $ids = array_column($this->actingAs($this->carla)->getJson("/api/portal/awards/{$carlaToReview}/candidates")->json('data'), 'id');
        $this->assertContains($id, $ids);
    }

    public function test_ca60_ca83_ambiguous_matches_are_candidates(): void
    {
        $first = $this->manualAward($this->carla, ['title' => 'Best Paper', 'winners' => [$this->link($this->carla)]]);
        $second = $this->manualAward($this->bruno, ['title' => 'Best Paper', 'winners' => [$this->link($this->bruno)]]);
        $id = $this->anaToReview('Best Paper', 2024);

        $ids = array_column($this->actingAs($this->ana)->getJson("/api/portal/awards/{$id}/candidates")->assertOk()->json('data'), 'id');
        sort($ids);
        $this->assertSame([$first, $second], $ids);
    }

    public function test_ca83_no_candidates_returns_empty_list(): void
    {
        $id = $this->anaToReview();

        $this->actingAs($this->ana)->getJson("/api/portal/awards/{$id}/candidates")->assertOk()->assertExactJson(['data' => []]);
    }

    public function test_ca84_choosing_candidate_links_same_name_winner_and_removes_empty_award_to_review(): void
    {
        $this->advise($this->carla, $this->ana);
        $candidate = $this->manualAward($this->carla, [
            'title' => 'Best Paper SBES',
            'winners' => [$this->link($this->carla), ['name' => 'ANA  souza', 'recipient_type' => 'student']],
        ]);
        $id = $this->anaToReview('Melhor artigo SBES', 2024);

        $this->actingAs($this->ana)->postJson("/api/portal/awards/{$id}/candidates/{$candidate}/include")
            ->assertOk()
            ->assertJsonPath('data.id', $candidate)
            ->assertJsonCount(2, 'data.winners')
            ->assertJsonPath('data.winners.1.user_id', $this->ana->id);

        $this->assertSame([$candidate], $this->myAwardIds($this->ana));
        $this->assertNotContains($id, $this->adminAwardIds());

        // O item do Lattes da Ana aponta para o candidato: o reenvio conta como já existente.
        $this->upload($this->ana, [$this->lattesItem('Melhor artigo SBES', 2024)])
            ->assertJsonPath('awards_summary.already_existing', 1);
        $this->assertSame([$candidate], $this->myAwardIds($this->ana));
    }

    public function test_ca84_choosing_candidate_adds_user_and_keeps_award_to_review_with_other_linked_winner(): void
    {
        $this->advise($this->carla, $this->ana);
        $candidate = $this->manualAward($this->carla, ['title' => 'Best Paper SBES', 'winners' => [$this->link($this->carla)]]);
        $id = $this->anaToReview('Melhor artigo SBES', 2024);
        $this->upload($this->bruno, [$this->lattesItem('Melhor artigo SBES', 2024)])->assertJsonPath('awards_summary.added', 1);

        $this->actingAs($this->ana)->postJson("/api/portal/awards/{$id}/candidates/{$candidate}/include")
            ->assertOk()
            ->assertJsonCount(2, 'data.winners')
            ->assertJsonPath('data.winners.1.user_id', $this->ana->id)
            ->assertJsonPath('data.winners.1.name', 'Ana Souza')
            ->assertJsonPath('data.winners.1.recipient_type', 'student');

        $remaining = collect($this->myAwards($this->bruno))->firstWhere('id', $id);
        $this->assertNotNull($remaining);
        // Ana sai dos premiados; o prêmio a revisar continua, com Bruno como premiado vinculado.
        $this->assertSame(['Bruno Lima'], array_column($remaining['winners'], 'name'));
        $this->assertContains($candidate, $this->myAwardIds($this->ana));
    }

    public function test_ca85_user_already_linked_in_candidate_is_refused(): void
    {
        // Prêmio da orientadora em que Ana já é premiada vinculada, com outro nome.
        $this->advise($this->carla, $this->ana);
        $first = $this->manualAward($this->carla, ['title' => 'Best Paper', 'winners' => [$this->link($this->carla), $this->link($this->ana)]]);
        $id = $this->anaToReview('Best Paper SBES', 2024);

        $this->actingAs($this->ana)->postJson("/api/portal/awards/{$id}/candidates/{$first}/include")
            ->assertUnprocessable()->assertJsonPath('errors.0.field', 'candidate');

        $this->assertContains($id, $this->myAwardIds($this->ana));
    }

    public function test_ca86_award_outside_candidate_list_is_refused(): void
    {
        $stranger = $this->manualAward($this->bruno, ['title' => 'Prêmio Estranho', 'winners' => [$this->link($this->bruno)]]);
        $id = $this->anaToReview();

        $this->actingAs($this->ana)->postJson("/api/portal/awards/{$id}/candidates/{$stranger}/include")
            ->assertUnprocessable()->assertJsonPath('errors.0.field', 'candidate');

        $this->assertContains($id, $this->myAwardIds($this->ana));
        $this->assertNotContains($stranger, $this->myAwardIds($this->ana));
    }

    public function test_ca87_inclusion_that_makes_candidate_identical_marks_newer_as_possible_duplicate(): void
    {
        $this->advise($this->carla, $this->ana);
        $older = $this->manualAward($this->carla, ['title' => 'Best Paper SBES', 'winners' => [$this->link($this->carla), $this->link($this->ana)]]);
        $newer = $this->manualAward($this->carla, ['title' => 'Best Paper SBES', 'winners' => [$this->link($this->carla)]]);
        $id = $this->anaToReview('Melhor artigo SBES', 2024);

        $this->actingAs($this->ana)->postJson("/api/portal/awards/{$id}/candidates/{$newer}/include")
            ->assertOk()
            ->assertJsonPath('data.possible_duplicate_of', $older);
    }

    public function test_ca88_non_involved_cannot_list_or_choose_candidates(): void
    {
        $this->advise($this->carla, $this->ana);
        $candidate = $this->manualAward($this->carla, ['title' => 'Best Paper SBES', 'winners' => [$this->link($this->carla)]]);
        $id = $this->anaToReview('Melhor artigo SBES', 2024);

        $this->actingAs($this->bruno)->getJson("/api/portal/awards/{$id}/candidates")
            ->assertForbidden()->assertJsonStructure(['errors' => [['description']]]);
        $this->actingAs($this->bruno)->postJson("/api/portal/awards/{$id}/candidates/{$candidate}/include")->assertForbidden();

        $this->assertContains($id, $this->myAwardIds($this->ana));
    }

    public function test_coordination_lists_candidates_and_includes_a_linked_winner(): void
    {
        $this->advise($this->carla, $this->ana);
        $candidate = $this->manualAward($this->carla, ['title' => 'Best Paper SBES', 'winners' => [$this->link($this->carla)]]);
        $id = $this->anaToReview('Melhor artigo SBES', 2024);
        $admin = $this->admin();

        $this->actingAs($admin)->getJson("/api/admin/awards/{$id}/candidates")
            ->assertOk()->assertJsonPath('data.0.id', $candidate);
        $this->actingAs($admin)->postJson("/api/admin/awards/{$id}/candidates/{$candidate}/include", ['user_id' => $this->bruno->id])
            ->assertUnprocessable()->assertJsonPath('errors.0.field', 'user_id');

        $this->actingAs($admin)->postJson("/api/admin/awards/{$id}/candidates/{$candidate}/include", ['user_id' => $this->ana->id])
            ->assertOk()->assertJsonPath('data.winners.1.user_id', $this->ana->id);
        $this->assertSame([$candidate], $this->myAwardIds($this->ana));
    }
}
