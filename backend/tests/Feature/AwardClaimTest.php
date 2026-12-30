<?php

namespace Tests\Feature;

use App\Models\Award;
use App\Models\AwardCategory;
use App\Models\AwardWinner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Reivindicar prêmio, exclusão de usuário e possível duplicata
 * (docs/spec-premios.md, RF-05, RF-06 e RF-12).
 */
class AwardClaimTest extends TestCase
{
    use RefreshDatabase;

    private User $carla;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carla = User::factory()->create(['name' => 'Carla Mendes', 'type' => 'professor', 'is_approved' => true]);
    }

    private function linked(User $user): array
    {
        return ['user_id' => $user->id, 'name' => $user->name, 'recipient_type' => $user->type->value];
    }

    private function payload(array $winners, array $overrides = []): array
    {
        return array_merge([
            'title' => 'Best Paper – SBES 2024',
            'winners' => $winners,
            'year' => 2024,
            'scope' => 'national',
            'award_category_id' => AwardCategory::where('name', 'Best paper')->value('id'),
            'description' => 'Melhor artigo do Simpósio Brasileiro de Engenharia de Software.',
        ], $overrides);
    }

    /** Prêmio cadastrado pela Carla com "Ana Souza" ainda sem conta. */
    private function awardWithUnlinkedAna(array $overrides = []): Award
    {
        $id = $this->actingAs($this->carla)->postJson('/api/portal/awards', $this->payload([
            $this->linked($this->carla),
            ['name' => 'Ana Souza', 'recipient_type' => 'student'],
        ], $overrides))->assertCreated()->json('data.id');

        return Award::findOrFail($id);
    }

    private function unlinkedAna(Award $award): AwardWinner
    {
        return $award->winners()->where('name', 'Ana Souza')->firstOrFail();
    }

    private function claim(User $as, Award $award, AwardWinner $winner)
    {
        return $this->actingAs($as)->postJson("/api/portal/awards/{$award->id}/winners/{$winner->id}/claim");
    }

    public function test_ca26_claimable_lists_unlinked_winners_with_my_name(): void
    {
        $award = $this->awardWithUnlinkedAna();
        $alreadyMine = $this->awardWithUnlinkedAna(['title' => 'Outro prêmio', 'confirm_similar' => true]);
        $ana = User::factory()->create(['name' => 'ÂNA  souza', 'type' => 'professor', 'is_approved' => true]);
        $alreadyMine->winners()->create(['user_id' => $ana->id, 'name' => 'Ana Souza', 'recipient_type' => 'student']);

        $this->actingAs($ana)->getJson('/api/portal/awards/claimable')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $award->id)
            ->assertJsonPath('data.0.claimable_winner_id', $this->unlinkedAna($award)->id);
    }

    public function test_ca27_claim_links_winner_keeping_recorded_type(): void
    {
        $award = $this->awardWithUnlinkedAna();
        $ana = User::factory()->create(['name' => 'Ana Souza', 'type' => 'professor', 'is_approved' => true]);

        $this->claim($ana, $award, $this->unlinkedAna($award))->assertOk();

        $this->actingAs($ana)->getJson('/api/portal/awards')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.winners.1.user_id', $ana->id)
            ->assertJsonPath('data.0.winners.1.recipient_type', 'student');
    }

    public function test_ca28_name_must_match(): void
    {
        $award = $this->awardWithUnlinkedAna();
        $other = User::factory()->create(['name' => 'Ana S. Souza', 'type' => 'student']);

        $this->claim($other, $award, $this->unlinkedAna($award))->assertStatus(422);
        $this->assertNull($this->unlinkedAna($award)->user_id);
    }

    public function test_ca29_winner_already_linked_cannot_be_claimed(): void
    {
        $award = $this->awardWithUnlinkedAna();
        $first = User::factory()->create(['name' => 'Ana Souza', 'type' => 'student']);
        $homonym = User::factory()->create(['name' => 'Ana Souza', 'type' => 'student']);
        $winner = $this->unlinkedAna($award);

        $this->claim($first, $award, $winner)->assertOk();
        $this->claim($homonym, $award, $winner)->assertStatus(422);
        $this->assertSame($first->id, $winner->fresh()->user_id);
    }

    public function test_ca29_winner_of_another_award_is_not_found(): void
    {
        $award = $this->awardWithUnlinkedAna();
        $otherAward = $this->awardWithUnlinkedAna(['title' => 'Outro prêmio', 'confirm_similar' => true]);
        $ana = User::factory()->create(['name' => 'Ana Souza', 'type' => 'student']);

        $this->claim($ana, $award, $this->unlinkedAna($otherAward))->assertNotFound();
    }

    public function test_ca30_cannot_claim_when_already_linked_in_the_same_award(): void
    {
        $award = $this->awardWithUnlinkedAna();
        $ana = User::factory()->create(['name' => 'Ana Souza', 'type' => 'student']);
        $award->winners()->create(['user_id' => $ana->id, 'name' => 'Ana Souza', 'recipient_type' => 'professor']);

        $this->claim($ana, $award, $this->unlinkedAna($award))->assertStatus(422);
    }

    public function test_ca31_claim_that_creates_a_twin_is_accepted_and_marked(): void
    {
        $ana = User::factory()->create(['name' => 'Ana Souza', 'type' => 'student']);
        $older = $this->actingAs($ana)->postJson('/api/portal/awards', $this->payload([
            $this->linked($ana), $this->linked($this->carla),
        ]))->assertCreated()->json('data.id');

        // A Carla cadastra o mesmo prêmio com a Ana só pelo nome (identidade diferente).
        $newer = $this->awardWithUnlinkedAna(['confirm_similar' => true]);

        $this->claim($ana, $newer, $this->unlinkedAna($newer))->assertOk();

        $admin = User::factory()->admin()->create(['type' => 'professor', 'is_approved' => true]);
        $awards = collect($this->actingAs($admin)->getJson('/api/admin/awards')->assertOk()->json('data'))->keyBy('id');
        $this->assertSame($older, $awards[$newer->id]['possible_duplicate_of']);
        $this->assertNull($awards[$older]['possible_duplicate_of']);
        $this->assertDatabaseCount('awards', 2);
    }

    public function test_ca32_new_account_is_never_linked_automatically(): void
    {
        $award = $this->awardWithUnlinkedAna();

        User::factory()->create(['name' => 'Ana Souza', 'type' => 'student']);

        $this->assertNull($this->unlinkedAna($award)->user_id);
    }

    public function test_ca33_deleted_user_becomes_unlinked_and_is_still_protected(): void
    {
        $ana = User::factory()->create(['name' => 'Ana Souza', 'type' => 'student']);
        $this->actingAs($ana)->postJson('/api/portal/awards', $this->payload([
            $this->linked($ana), $this->linked($this->carla),
        ]))->assertCreated();

        $ana->delete();

        $this->actingAs($this->carla)->getJson('/api/portal/awards')
            ->assertJsonPath('data.0.winners.0.name', 'Ana Souza')
            ->assertJsonPath('data.0.winners.0.user_id', null);

        // O mesmo prêmio, agora com a Ana só pelo nome, é duplicata.
        $this->actingAs($this->carla)->postJson('/api/portal/awards', $this->payload([
            $this->linked($this->carla), ['name' => 'Ana Souza', 'recipient_type' => 'student'],
        ]))->assertStatus(409)->assertJsonPath('errors.0.description', 'Este prêmio já está registrado.');
    }

    /** O prêmio como a coordenação o vê na lista. */
    private function adminAward(User $admin, int $id): array
    {
        $award = collect($this->actingAs($admin)->getJson('/api/admin/awards')->assertOk()->json('data'))->firstWhere('id', $id);
        $this->assertNotNull($award);

        return $award;
    }

    public function test_ca34_ca35_deletion_that_creates_twins_marks_newer_until_resolved(): void
    {
        $ana = User::factory()->create(['name' => 'Ana Souza', 'type' => 'student']);
        $older = $this->actingAs($ana)->postJson('/api/portal/awards', $this->payload([
            $this->linked($ana), $this->linked($this->carla),
        ]))->assertCreated()->json('data.id');
        $newer = $this->awardWithUnlinkedAna(['confirm_similar' => true]);

        $ana->delete();

        $admin = User::factory()->admin()->create(['type' => 'professor', 'is_approved' => true]);
        $this->assertSame($older, $this->adminAward($admin, $newer->id)['possible_duplicate_of']);

        // CA-35: excluir o mais antigo desfaz a coincidência.
        $this->actingAs($admin)->deleteJson("/api/admin/awards/{$older}")->assertNoContent();
        $this->assertNull($this->adminAward($admin, $newer->id)['possible_duplicate_of']);

        // Com a marca limpa, o prêmio voltou a ter chave: um igual é duplicata.
        $this->actingAs($this->carla)->postJson('/api/portal/awards', $this->payload([
            $this->linked($this->carla), ['name' => 'Ana Souza', 'recipient_type' => 'student'],
        ]))->assertStatus(409)->assertJsonPath('duplicate_of', $newer->id);
    }

    public function test_ca35_editing_one_of_the_twins_clears_the_mark(): void
    {
        $ana = User::factory()->create(['name' => 'Ana Souza', 'type' => 'student']);
        $this->actingAs($ana)->postJson('/api/portal/awards', $this->payload([
            $this->linked($ana), $this->linked($this->carla),
        ]))->assertCreated();
        $newer = $this->awardWithUnlinkedAna(['confirm_similar' => true]);
        $ana->delete();

        $this->actingAs($this->carla)->postJson("/api/portal/awards/{$newer->id}", $this->payload([
            $this->linked($this->carla), ['name' => 'Ana Souza', 'recipient_type' => 'student'],
        ], ['title' => 'Best Paper – SBRC 2024', 'confirm_similar' => true]))->assertOk();

        $admin = User::factory()->admin()->create(['type' => 'professor', 'is_approved' => true]);
        $this->assertNull($this->adminAward($admin, $newer->id)['possible_duplicate_of']);
    }

    public function test_ca55_marked_award_can_be_edited_without_undoing_the_coincidence(): void
    {
        $ana = User::factory()->create(['name' => 'Ana Souza', 'type' => 'student']);
        $older = $this->actingAs($ana)->postJson('/api/portal/awards', $this->payload([
            $this->linked($ana), $this->linked($this->carla),
        ]))->assertCreated()->json('data.id');
        $newer = $this->awardWithUnlinkedAna(['confirm_similar' => true]);
        $ana->delete();

        // A coordenação corrige só a descrição: não é recusada e a marca continua.
        $admin = User::factory()->admin()->create(['type' => 'professor', 'is_approved' => true]);
        $this->actingAs($admin)->postJson("/api/admin/awards/{$newer->id}", $this->payload([
            $this->linked($this->carla), ['name' => 'Ana Souza', 'recipient_type' => 'student'],
        ], ['description' => 'Descrição corrigida pela coordenação do programa.']))
            ->assertOk()
            ->assertJsonPath('data.possible_duplicate_of', $older);
    }
}
