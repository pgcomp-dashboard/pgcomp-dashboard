<?php

namespace Tests\Feature;

use App\Models\Award;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Prêmios vindos da antiga importação em lote (planilha ou redes sociais) continuam no banco:
 * a origem e o link do post seguem visíveis só para a coordenação (RF-19).
 */
class AwardSourceVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private const POST = 'https://www.instagram.com/p/premio-sbes/';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create(['type' => 'professor', 'is_approved' => true]);
    }

    private function socialMediaAward(): Award
    {
        return Award::factory()->create([
            'title' => 'Best Paper SBES',
            'source' => 'social_media',
            'source_reference' => self::POST,
        ]);
    }

    public function test_ca93_coordination_sees_source_and_post_link(): void
    {
        $id = $this->socialMediaAward()->id;

        $award = $this->actingAs($this->admin)->getJson('/api/admin/awards')->assertOk()->json('data.0');
        $this->assertSame('social_media', $award['source']);
        $this->assertSame('Redes sociais', $award['source_label']);
        $this->assertSame(self::POST, $award['post_url']);

        $this->getJson("/api/admin/awards/{$id}")->assertOk()->assertJsonPath('data.post_url', self::POST);
    }

    public function test_ca96_public_listing_exposes_neither_source_nor_post_link(): void
    {
        $this->socialMediaAward();

        $response = $this->getJson('/api/public/awards')->assertOk()->assertJsonCount(1, 'data');

        foreach (['source', 'source_label', 'source_reference', 'post_url'] as $key) {
            $this->assertArrayNotHasKey($key, $response->json('data.0'));
        }
        $this->assertStringNotContainsString('instagram', $response->getContent());
    }
}
