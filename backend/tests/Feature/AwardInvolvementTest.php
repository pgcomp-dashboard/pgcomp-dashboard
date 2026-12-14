<?php

namespace Tests\Feature;

use App\Models\Award;
use App\Models\AwardCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Envolvidos, edição, exclusão e sair do prêmio (docs/spec-premios.md, RF-03 e RF-04).
 */
class AwardInvolvementTest extends TestCase
{
    use RefreshDatabase;

    private User $ana;      // cadastrante
    private User $carla;    // premiada vinculada
    private User $outsider; // não participa

    protected function setUp(): void
    {
        parent::setUp();
        $this->ana = User::factory()->create(['name' => 'Ana Souza', 'type' => 'student']);
        $this->carla = User::factory()->create(['name' => 'Carla Mendes', 'type' => 'professor', 'is_approved' => true]);
        $this->outsider = User::factory()->create(['type' => 'student']);
    }

    private function linked(User $user): array
    {
        return ['user_id' => $user->id, 'name' => $user->name, 'recipient_type' => $user->type->value];
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Best Paper – SBES 2024',
            'winners' => [$this->linked($this->ana), $this->linked($this->carla)],
            'year' => 2024,
            'scope' => 'national',
            'award_category_id' => AwardCategory::where('name', 'Best paper')->value('id'),
            'description' => 'Melhor artigo do Simpósio Brasileiro de Engenharia de Software.',
        ], $overrides);
    }

    private function sharedAward(): int
    {
        return $this->actingAs($this->ana)->postJson('/api/portal/awards', $this->payload())
            ->assertCreated()->json('data.id');
    }

    public function test_ca16_my_awards_lists_only_awards_where_i_am_involved(): void
    {
        $shared = $this->sharedAward();
        $outsiderAward = $this->actingAs($this->outsider)->postJson('/api/portal/awards', $this->payload([
            'title' => 'Prêmio de outra pessoa',
            'winners' => [$this->linked($this->outsider)],
        ]))->assertCreated()->json('data.id');

        $this->actingAs($this->carla)->getJson('/api/portal/awards')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $shared);
        $this->actingAs($this->outsider)->getJson('/api/portal/awards')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $outsiderAward);
    }

    public function test_ca17_any_involved_person_edits_for_everyone(): void
    {
        $id = $this->sharedAward();

        $this->actingAs($this->carla)
            ->postJson("/api/portal/awards/{$id}", $this->payload(['description' => 'Descrição corrigida pela coautora.']))
            ->assertOk();

        $this->actingAs($this->ana)->getJson('/api/portal/awards')
            ->assertJsonPath('data.0.description', 'Descrição corrigida pela coautora.');
        $this->getJson('/api/public/awards')
            ->assertJsonPath('data.0.description', 'Descrição corrigida pela coautora.');
    }

    public function test_ca17_saving_without_changes_is_not_a_duplicate_of_itself(): void
    {
        $id = $this->sharedAward();

        $this->actingAs($this->ana)->postJson("/api/portal/awards/{$id}", $this->payload())->assertOk();
    }

    public function test_ca18_outsider_cannot_edit_download_or_delete(): void
    {
        Storage::fake();
        $id = $this->actingAs($this->ana)->post('/api/portal/awards', $this->payload([
            'attachment' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'),
        ]), ['Accept' => 'application/json'])->assertCreated()->json('data.id');

        $this->actingAs($this->outsider)->postJson("/api/portal/awards/{$id}", $this->payload([
            'winners' => [$this->linked($this->ana), $this->linked($this->carla)],
        ]))->assertForbidden();
        $this->actingAs($this->outsider)->getJson("/api/portal/awards/{$id}/attachment")->assertForbidden();
        $this->actingAs($this->outsider)->deleteJson("/api/portal/awards/{$id}")->assertForbidden();

        $this->assertDatabaseHas('awards', ['id' => $id, 'title' => 'Best Paper – SBES 2024']);
    }

    public function test_ca19_involved_person_cannot_remove_self_through_edit(): void
    {
        $id = $this->sharedAward();

        $this->actingAs($this->carla)
            ->postJson("/api/portal/awards/{$id}", $this->payload(['winners' => [$this->linked($this->ana)]]))
            ->assertStatus(422);

        $this->assertDatabaseHas('award_winners', ['award_id' => $id, 'user_id' => $this->carla->id]);
    }

    public function test_ca20_submitter_removed_by_coauthor_stays_involved(): void
    {
        $id = $this->sharedAward();

        $this->actingAs($this->carla)
            ->postJson("/api/portal/awards/{$id}", $this->payload(['winners' => [$this->linked($this->carla)]]))
            ->assertOk();

        $this->actingAs($this->ana)->getJson('/api/portal/awards')
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id);
        $this->actingAs($this->ana)
            ->postJson("/api/portal/awards/{$id}", $this->payload([
                'winners' => [$this->linked($this->carla)],
                'description' => 'Ainda edito o que cadastrei.',
            ]))
            ->assertOk();
        $this->actingAs($this->ana)->deleteJson("/api/portal/awards/{$id}")->assertNoContent();
    }

    public function test_ca21_editing_legacy_award_requires_title_except_for_admin(): void
    {
        $legacy = Award::factory()->create(['user_id' => $this->ana->id, 'year' => 2020]);
        $legacy->winners()->create(['user_id' => $this->ana->id, 'name' => 'Ana Souza', 'recipient_type' => 'student']);
        $edit = $this->payload(['title' => null, 'year' => 2020, 'winners' => [$this->linked($this->ana)]]);

        $this->actingAs($this->ana)->postJson("/api/portal/awards/{$legacy->id}", $edit)->assertStatus(422);

        $admin = User::factory()->admin()->create(['type' => 'professor', 'is_approved' => true]);
        $this->actingAs($admin)->postJson("/api/admin/awards/{$legacy->id}", $edit)->assertOk();
    }

    public function test_ca22_only_submitter_or_admin_deletes_with_204(): void
    {
        $id = $this->sharedAward();

        $this->actingAs($this->carla)->deleteJson("/api/portal/awards/{$id}")->assertForbidden();
        $this->actingAs($this->ana)->deleteJson("/api/portal/awards/{$id}")->assertNoContent();
        $this->assertDatabaseMissing('awards', ['id' => $id]);

        $other = $this->sharedAward();
        $admin = User::factory()->admin()->create(['type' => 'professor', 'is_approved' => true]);
        $this->actingAs($admin)->deleteJson("/api/admin/awards/{$other}")->assertNoContent();
        $this->assertDatabaseMissing('awards', ['id' => $other]);
    }

    public function test_ca23_linked_winner_leaves_and_name_stays_unlinked(): void
    {
        $id = $this->sharedAward();

        $this->actingAs($this->carla)->postJson("/api/portal/awards/{$id}/leave")->assertNoContent();

        $this->actingAs($this->carla)->getJson('/api/portal/awards')->assertJsonCount(0, 'data');
        $this->actingAs($this->ana)->getJson('/api/portal/awards')
            ->assertJsonPath('data.0.winners.1.name', 'Carla Mendes')
            ->assertJsonPath('data.0.winners.1.user_id', null);
    }

    public function test_ca24_submitter_cannot_leave(): void
    {
        $id = $this->sharedAward();

        $this->actingAs($this->ana)->postJson("/api/portal/awards/{$id}/leave")->assertStatus(422);

        $this->assertDatabaseHas('award_winners', ['award_id' => $id, 'user_id' => $this->ana->id]);
    }

    public function test_ca25_non_linked_winner_cannot_leave(): void
    {
        $id = $this->sharedAward();

        $this->actingAs($this->outsider)->postJson("/api/portal/awards/{$id}/leave")->assertForbidden();
    }
}
