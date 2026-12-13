<?php

namespace Tests\Feature;

use App\Enums\UserRelationType;
use App\Models\Award;
use App\Models\AwardCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Categorias, pessoas para escolher premiados, importação, origem e listagem pública
 * (docs/spec-premios.md, RF-07 a RF-11).
 */
class AwardCatalogTest extends TestCase
{
    use RefreshDatabase;

    private function student(array $attributes = []): User
    {
        return User::factory()->create(['type' => 'student', ...$attributes]);
    }

    private function professor(array $attributes = []): User
    {
        return User::factory()->create(['type' => 'professor', 'is_approved' => true, ...$attributes]);
    }

    private function admin(): User
    {
        return User::factory()->admin()->create(['type' => 'professor', 'is_approved' => true]);
    }

    // ── RF-07 Categorias ──────────────────────────────────────────────────────

    public function test_ca36_user_creates_a_new_category_available_in_the_form(): void
    {
        $student = $this->student();

        $this->actingAs($student)->postJson('/api/portal/award-categories', ['name' => 'Prêmio Destaque Discente'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Prêmio Destaque Discente');

        $names = collect($this->actingAs($student)->getJson('/api/portal/award-categories')->json('data'))->pluck('name');
        $this->assertTrue($names->contains('Prêmio Destaque Discente'));
    }

    public function test_ca37_equivalent_name_returns_the_existing_category(): void
    {
        $existing = AwardCategory::where('name', 'Melhor dissertação de mestrado')->firstOrFail();
        $count = AwardCategory::count();

        $this->actingAs($this->student())
            ->postJson('/api/portal/award-categories', ['name' => '  MELHOR   dissertacao de mestrado '])
            ->assertOk()
            ->assertJsonPath('data.id', $existing->id)
            ->assertJsonPath('data.name', 'Melhor dissertação de mestrado');

        $this->assertSame($count, AwardCategory::count());
    }

    public function test_ca38_invalid_category_name_is_rejected(): void
    {
        $student = $this->student();

        foreach (['', 'x', str_repeat('a', 256)] as $name) {
            $this->actingAs($student)->postJson('/api/portal/award-categories', ['name' => $name])->assertStatus(422);
        }
    }

    public function test_ca39_guest_and_unapproved_professor_cannot_create_category(): void
    {
        $this->postJson('/api/portal/award-categories', ['name' => 'Nova categoria'])->assertUnauthorized();
        $this->actingAs($this->professor(['is_approved' => false]))
            ->postJson('/api/portal/award-categories', ['name' => 'Nova categoria'])
            ->assertForbidden();
    }

    public function test_ca40_admin_deletes_unused_category_with_204_and_used_one_with_409(): void
    {
        $admin = $this->admin();
        $unused = AwardCategory::create(['name' => 'Sem prêmios']);
        $used = Award::factory()->create()->award_category_id;

        $this->actingAs($admin)->deleteJson("/api/admin/award-categories/{$unused->id}")->assertNoContent();
        $this->actingAs($admin)->deleteJson("/api/admin/award-categories/{$used}")->assertStatus(409);
        $this->assertDatabaseHas('award_categories', ['id' => $used]);
    }

    // ── RF-08 Pessoas ─────────────────────────────────────────────────────────

    public function test_ca41_people_list_highlights_advisor_and_hides_personal_data(): void
    {
        $advisor = $this->professor(['name' => 'Carla Mendes', 'email' => 'carla@example.test']);
        $otherProfessor = $this->professor(['name' => 'Outro Docente']);
        $student = $this->student(['name' => 'Ana Souza']);
        $student->advisors()->attach($advisor->id, ['relation_type' => UserRelationType::ADVISOR]);
        $this->admin();

        $response = $this->actingAs($student)->getJson('/api/portal/award-people')->assertOk();

        $people = collect($response->json('data'))->keyBy('id');
        $this->assertTrue($people[$advisor->id]['related']);
        $this->assertFalse($people[$otherProfessor->id]['related']);
        $this->assertSame('professor', $people[$advisor->id]['type']);
        $this->assertSame('Ana Souza', $people[$student->id]['name']);
        $this->assertStringNotContainsString('carla@example.test', $response->getContent());
        $this->assertSame(['id', 'name', 'type', 'related'], array_keys($response->json('data.0')));

        // Para o docente, os orientandos vêm destacados.
        $people = collect($this->actingAs($advisor)->getJson('/api/portal/award-people')->json('data'))->keyBy('id');
        $this->assertTrue($people[$student->id]['related']);
    }

    public function test_ca42_guest_and_unapproved_professor_cannot_list_people(): void
    {
        $this->getJson('/api/portal/award-people')->assertUnauthorized();
        $this->actingAs($this->professor(['is_approved' => false]))
            ->getJson('/api/portal/award-people')
            ->assertForbidden();
    }

    // ── RF-09 Importação e RF-10 origem ───────────────────────────────────────

    private function importRow(array $overrides = []): array
    {
        return array_merge([
            'year' => 2024,
            'scope' => 'national',
            'award_category_name' => 'Best paper',
            'description' => 'Melhor artigo em evento nacional.',
            'url' => null,
            'winners' => [['name' => 'Pessoa Externa', 'recipient_type' => 'staff']],
        ], $overrides);
    }

    public function test_ca43_import_skips_duplicates_of_existing_awards_and_of_earlier_rows(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->postJson('/api/portal/awards/import', [
            $this->importRow(['title' => 'Best Paper – SBES 2024']),
        ])->assertCreated();
        $existingId = Award::firstOrFail()->id;

        $this->actingAs($admin)->postJson('/api/portal/awards/import', [
            $this->importRow(['title' => 'best paper – sbes 2024']),        // duplicata de prêmio existente
            $this->importRow(['title' => 'Melhor ferramenta 2024']),        // nova
            $this->importRow(['title' => 'Melhor Ferramenta 2024']),        // duplicata da linha anterior
        ])
            ->assertCreated()
            ->assertJsonPath('imported_count', 1)
            ->assertJsonCount(2, 'skipped_duplicates')
            ->assertJsonPath('skipped_duplicates.0.award_index', 1)
            ->assertJsonPath('skipped_duplicates.0.duplicate_of', $existingId)
            ->assertJsonPath('skipped_duplicates.1.award_index', 3);

        $this->assertDatabaseCount('awards', 2);
    }

    public function test_ca43_batch_made_only_of_duplicates_succeeds_importing_nothing(): void
    {
        $admin = $this->admin();
        $row = $this->importRow(['title' => 'Best Paper – SBES 2024']);
        $this->actingAs($admin)->postJson('/api/portal/awards/import', [$row])->assertCreated();

        $this->actingAs($admin)->postJson('/api/portal/awards/import', [$row, $row])
            ->assertCreated()
            ->assertJsonPath('imported_count', 0)
            ->assertJsonCount(2, 'skipped_duplicates');
    }

    public function test_ca44_rows_without_title_are_imported_as_before(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->postJson('/api/portal/awards/import', [$this->importRow(), $this->importRow()])
            ->assertCreated()
            ->assertJsonPath('imported_count', 2)
            ->assertJsonCount(0, 'skipped_duplicates');
    }

    public function test_ca45_ca46_source_is_shown_to_the_coordination(): void
    {
        $admin = $this->admin();
        $student = $this->student();
        $legacy = Award::factory()->create();

        $this->actingAs($admin)->postJson('/api/portal/awards/import', [$this->importRow()])->assertCreated();
        $this->actingAs($student)->postJson('/api/portal/awards', [
            'title' => 'Prêmio manual',
            'winners' => [['user_id' => $student->id, 'name' => $student->name, 'recipient_type' => 'student']],
            'year' => 2024,
            'scope' => 'national',
            'award_category_id' => AwardCategory::where('name', 'Best paper')->value('id'),
            'description' => 'Prêmio cadastrado pelo formulário.',
        ])->assertCreated();

        $sources = collect($this->actingAs($admin)->getJson('/api/admin/awards')->json('data'))
            ->mapWithKeys(fn ($a) => [$a['title'] ?? "#{$a['id']}" => $a['source']]);

        $this->assertSame('manual', $sources["#{$legacy->id}"]);
        $this->assertSame('manual', $sources['Prêmio manual']);
        $this->assertContains('spreadsheet', $sources->values()->all());
    }

    // ── RF-11 Listagem pública ────────────────────────────────────────────────

    public function test_ca47_ca48_public_listing_shows_title_and_hides_private_data(): void
    {
        $student = $this->student();
        $award = Award::factory()->create(['title' => 'Best Paper – SBES 2024', 'user_id' => $student->id]);
        $award->winners()->create(['user_id' => $student->id, 'name' => 'Ana Souza', 'recipient_type' => 'student']);
        $award->forceFill(['possible_duplicate_of' => Award::factory()->create()->id])->save();

        $response = $this->getJson('/api/public/awards')->assertOk();

        $body = $response->getContent();
        $this->assertSame('Best Paper – SBES 2024', collect($response->json('data'))->firstWhere('id', $award->id)['title']);
        foreach (['possible_duplicate_of', 'duplicate_key', 'user_id', 'source_reference'] as $key) {
            $this->assertStringNotContainsString("\"{$key}\"", $body, "A chave {$key} não deveria ser pública");
        }
    }
}
