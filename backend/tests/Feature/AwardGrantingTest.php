<?php

namespace Tests\Feature;

use App\Models\Award;
use App\Models\AwardCategory;
use App\Models\AwardGrantingType;
use App\Models\AwardGrantor;
use App\Models\User;
use App\Services\LattesAwardImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Forma de concessão e concedente do prêmio, separados do nome e do ano. */
class AwardGrantingTest extends TestCase
{
    use RefreshDatabase;

    private User $ana;

    private User $carla;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ana = User::factory()->create(['name' => 'Ana Souza', 'type' => 'student', 'is_approved' => true]);
        $this->carla = User::factory()->create(['name' => 'Carla Mendes', 'type' => 'professor', 'is_approved' => true]);
    }

    private function grantor(string $name): int
    {
        return AwardGrantor::firstOrCreate(['name' => $name])->id;
    }

    private function grantingType(string $name): int
    {
        return AwardGrantingType::where('name', $name)->value('id');
    }

    private function payload(User $winner, array $overrides = []): array
    {
        return array_merge([
            'title' => 'Best Paper',
            'granting_type_id' => $this->grantingType('Evento'),
            'grantor_id' => $this->grantor('SBES'),
            'winners' => [['user_id' => $winner->id, 'name' => $winner->name, 'recipient_type' => $winner->type->value]],
            'year' => 2024,
            'scope' => 'national',
            'award_category_id' => AwardCategory::where('name', 'Best paper')->value('id'),
            'description' => 'Melhor artigo do simpósio.',
        ], $overrides);
    }

    private function register(User $as, array $overrides = [])
    {
        return $this->actingAs($as)->postJson('/api/portal/awards', $this->payload($as, $overrides));
    }

    private function importLattes(User $owner, string $title, string $promoter = 'SBC'): array
    {
        $summary = app(LattesAwardImporter::class)->import($owner, (string) $owner->id, [
            ['title' => $title, 'title_en' => '', 'promoter' => $promoter, 'year' => '2024'],
        ]);

        return array_filter($summary);
    }

    public function test_granting_types_come_seeded_with_other_last(): void
    {
        $names = $this->actingAs($this->ana)->getJson('/api/portal/award-granting-types')->assertOk()->json('data.*.name');

        $this->assertSame(['Edital ou concurso', 'Evento', 'Título honorífico', 'Votação', 'Outro'], $names);
    }

    public function test_only_admin_creates_granting_types(): void
    {
        $this->actingAs($this->carla);
        $this->assertGreaterThanOrEqual(400, $this->postJson('/api/portal/award-granting-types', ['name' => 'Sorteio'])->status());
        $this->postJson('/api/admin/award-granting-types', ['name' => 'Sorteio'])->assertForbidden();
        $this->assertDatabaseMissing('award_granting_types', ['name' => 'Sorteio']);

        $this->actingAs(User::factory()->admin()->create());
        $id = $this->postJson('/api/admin/award-granting-types', ['name' => 'Indicação'])->assertCreated()->json('data.id');
        $this->postJson('/api/admin/award-granting-types', ['name' => 'Indicação'])->assertStatus(422);
        $this->putJson("/api/admin/award-granting-types/{$id}", ['name' => 'Indicação interna'])->assertOk();
        $this->deleteJson("/api/admin/award-granting-types/{$id}")->assertNoContent();
    }

    public function test_options_in_use_cannot_be_deleted(): void
    {
        $this->register($this->ana)->assertCreated();

        $this->actingAs(User::factory()->admin()->create());
        $this->deleteJson('/api/admin/award-granting-types/' . $this->grantingType('Evento'))->assertStatus(409);
        $this->deleteJson('/api/admin/award-grantors/' . $this->grantor('SBES'))->assertStatus(409);
        $this->getJson('/api/admin/award-grantors')->assertOk()->assertJsonPath('data.0.awards_count', 1);
    }

    public function test_any_approved_user_adds_a_grantor_without_duplicating_equivalent_names(): void
    {
        $id = $this->actingAs($this->ana)->postJson('/api/portal/award-grantors', ['name' => 'Colegiado do PGCOMP'])
            ->assertCreated()->json('data.id');

        $this->actingAs($this->carla)->postJson('/api/portal/award-grantors', ['name' => ' colegiado  do pgcomp '])
            ->assertOk()->assertJsonPath('data.id', $id);
        $this->postJson('/api/portal/award-grantors', ['name' => 'x'])->assertStatus(422);
        $this->getJson('/api/portal/award-grantors')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_award_returns_both_fields_and_they_are_optional(): void
    {
        $this->register($this->ana)->assertCreated()
            ->assertJsonPath('data.title', 'Best Paper')
            ->assertJsonPath('data.granting_type_name', 'Evento')
            ->assertJsonPath('data.grantor_name', 'SBES');
        $this->getJson('/api/public/awards')
            ->assertJsonPath('data.0.granting_type_name', 'Evento')
            ->assertJsonPath('data.0.grantor_name', 'SBES');

        $this->register($this->carla, ['granting_type_id' => null, 'grantor_id' => null])->assertCreated()
            ->assertJsonPath('data.grantor_name', null);
        $this->register($this->ana, ['grantor_id' => 99999])->assertStatus(422);
        $this->register($this->ana, ['granting_type_id' => 99999])->assertStatus(422);
    }

    public function test_grantor_can_be_edited_and_cleared_but_survives_when_omitted(): void
    {
        $id = $this->register($this->ana)->json('data.id');

        $omitted = $this->payload($this->ana);
        unset($omitted['grantor_id']);
        $this->postJson("/api/portal/awards/{$id}", $omitted)->assertOk()->assertJsonPath('data.grantor_name', 'SBES');
        $this->register($this->ana)->assertStatus(409)->assertJsonPath('duplicate_of', $id);

        $this->postJson("/api/portal/awards/{$id}", $this->payload($this->ana, ['grantor_id' => $this->grantor('SBRC')]))
            ->assertOk()->assertJsonPath('data.grantor_name', 'SBRC');
        $this->postJson("/api/portal/awards/{$id}", $this->payload($this->ana, ['grantor_id' => null]))
            ->assertOk()->assertJsonPath('data.grantor_name', null);
    }

    public function test_grantor_distinguishes_duplicates_and_granting_type_does_not(): void
    {
        $id = $this->register($this->ana)->assertCreated()->json('data.id');

        $this->register($this->ana, ['granting_type_id' => $this->grantingType('Votação')])
            ->assertStatus(409)->assertJsonPath('duplicate_of', $id);
        $this->register($this->ana, ['grantor_id' => $this->grantor('SBRC')])
            ->assertStatus(409)->assertJsonPath('similar.0.grantor_name', 'SBES');
        $this->register($this->ana, ['grantor_id' => $this->grantor('SBRC'), 'confirm_similar' => true])->assertCreated();
    }

    public function test_batch_import_resolves_type_and_creates_missing_grantor(): void
    {
        $row = fn (string $grantedBy, string $type = 'Evento') => [
            'title' => 'Best Paper',
            'granting_type_name' => $type,
            'granted_by' => $grantedBy,
            'year' => 2024,
            'scope' => 'national',
            'award_category_name' => 'Best paper',
            'description' => 'Melhor artigo do simpósio.',
            'url' => null,
            'winners' => [['name' => 'Ana Souza', 'recipient_type' => 'student']],
        ];

        $this->actingAs($this->ana)->postJson('/api/portal/awards/import', [$row('SBES', 'Sorteio')])->assertStatus(422);
        $this->postJson('/api/portal/awards/import', [$row('SBES'), $row('SBRC'), $row('sbes')])
            ->assertSuccessful()
            ->assertJsonPath('imported_count', 2)
            ->assertJsonPath('skipped_duplicates.0.award_index', 3);

        $this->assertDatabaseCount('award_grantors', 2);
        $this->assertSame(2, Award::where('granting_type_id', $this->grantingType('Evento'))->count());
    }

    public function test_lattes_promoter_becomes_the_grantor_of_the_award_to_review(): void
    {
        $this->importLattes($this->ana, 'Menção Honrosa no CTD', 'Sociedade Brasileira de Computação');

        $award = Award::toReview()->firstOrFail();
        $this->assertSame('Sociedade Brasileira de Computação', $award->grantor->name);
        $this->assertNull($award->granting_type_id);

        // Outro currículo com a entidade escrita de outro jeito ainda é o mesmo prêmio.
        $this->assertSame(['added' => 1], $this->importLattes($this->carla, 'Menção Honrosa no CTD', 'SBC'));
    }

    public function test_lattes_item_with_the_event_in_the_name_matches_the_split_award(): void
    {
        $id = $this->register($this->ana)->json('data.id');

        $this->assertSame(['added' => 1], $this->importLattes($this->carla, 'Best Paper – SBES 2024'));
        $this->assertTrue(Award::find($id)->hasLinkedWinner($this->carla));
    }

    public function test_lattes_item_with_the_same_name_matches_only_the_same_grantor(): void
    {
        $id = $this->register($this->ana)->json('data.id');

        $this->assertSame(['created_to_review' => 1], $this->importLattes($this->carla, 'Best Paper', 'SBRC'));
        $toReview = Award::toReview()->firstOrFail();
        $this->actingAs($this->carla)->getJson("/api/portal/awards/{$toReview->id}/candidates")
            ->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.grantor_name', 'SBES');
        $toReview->delete();

        $bruno = User::factory()->create(['name' => 'Bruno Lima', 'type' => 'professor', 'is_approved' => true]);
        $this->assertSame(['added' => 1], $this->importLattes($bruno, 'Best Paper', 'SBES'));
    }

    public function test_leaving_the_same_award_of_two_grantors_keeps_both_refusals(): void
    {
        foreach (['SBES', 'SBRC'] as $grantor) {
            $id = $this->register($this->carla, [
                'grantor_id' => $this->grantor($grantor),
                'confirm_similar' => true,
                'winners' => [$this->payload($this->carla)['winners'][0], $this->payload($this->ana)['winners'][0]],
            ])->assertCreated()->json('data.id');
            $this->actingAs($this->ana)->postJson("/api/portal/awards/{$id}/leave")->assertSuccessful();
        }

        $this->assertSame(['already_existing' => 1], $this->importLattes($this->ana, 'Best Paper – SBES 2024'));
        $this->assertSame(['already_existing' => 1], $this->importLattes($this->ana, 'Best Paper – SBRC 2024'));
    }
}
