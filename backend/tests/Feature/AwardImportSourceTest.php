<?php

namespace Tests\Feature;

use App\Models\AwardCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Origem e link do post na importação em lote (docs/spec-premios-lattes.md, RF-19).
 */
class AwardImportSourceTest extends TestCase
{
    use RefreshDatabase;

    private const POST = 'https://www.instagram.com/p/premio-sbes/';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create(['type' => 'professor', 'is_approved' => true]);
        AwardCategory::firstOrCreate(['name' => 'Best paper']);
    }

    private function row(array $overrides = []): array
    {
        return [
            'title' => 'Best Paper SBES',
            'year' => 2024,
            'scope' => 'national',
            'award_category_name' => 'Best paper',
            'description' => 'Melhor artigo do Simpósio Brasileiro de Engenharia de Software.',
            'url' => null,
            'winners' => [['name' => 'Carla Mendes', 'recipient_type' => 'professor']],
            ...$overrides,
        ];
    }

    private function import(array $rows)
    {
        return $this->actingAs($this->admin)->postJson('/api/portal/awards/import', $rows);
    }

    private function coordinationList(): array
    {
        return $this->actingAs($this->admin)->getJson('/api/admin/awards')->assertOk()->json('data');
    }

    public function test_ca93_social_media_row_keeps_source_and_post_link(): void
    {
        $this->import([$this->row(['source' => 'social_media', 'post_url' => self::POST])])->assertCreated();

        [$award] = $this->coordinationList();
        $this->assertSame('social_media', $award['source']);
        $this->assertSame('Redes sociais', $award['source_label']);
        $this->assertSame(self::POST, $award['post_url']);

        $this->getJson("/api/admin/awards/{$award['id']}")->assertOk()->assertJsonPath('data.post_url', self::POST);
    }

    public function test_ca94_row_without_source_is_imported_as_spreadsheet(): void
    {
        $this->import([
            $this->row(),
            $this->row(['title' => 'Menção honrosa', 'source' => null, 'post_url' => null]),
        ])->assertCreated()->assertJsonPath('imported_count', 2);

        foreach ($this->coordinationList() as $award) {
            $this->assertSame('spreadsheet', $award['source']);
            $this->assertSame('Planilha', $award['source_label']);
            $this->assertNull($award['post_url']);
        }
    }

    public function test_ca95_invalid_source_or_post_link_rejects_the_whole_batch(): void
    {
        $invalid = [
            ['source', 'lattes'],
            ['source', 'manual'],
            ['source', 'jornal'],
            ['post_url', 'instagram do pgcomp'],
            ['post_url', 'javascript://alert(1)'],
        ];

        foreach ($invalid as [$field, $value]) {
            $response = $this->import([$this->row(), $this->row(['title' => 'Outro prêmio', $field => $value])])
                ->assertUnprocessable();

            $this->assertSame(["awards.1.{$field}"], array_column($response->json('errors'), 'field'), $value);
        }

        $this->assertSame([], $this->coordinationList());
    }

    public function test_ca96_public_listing_exposes_neither_source_nor_post_link(): void
    {
        $this->import([$this->row(['source' => 'social_media', 'post_url' => self::POST])])->assertCreated();

        $response = $this->getJson('/api/public/awards')->assertOk()->assertJsonCount(1, 'data');

        foreach (['source', 'source_label', 'source_reference', 'post_url'] as $key) {
            $this->assertArrayNotHasKey($key, $response->json('data.0'));
        }
        $this->assertStringNotContainsString('instagram', $response->getContent());
    }
}
