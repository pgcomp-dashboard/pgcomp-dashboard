<?php

namespace Tests\Feature;

use App\Models\AwardCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Visibilidade do prêmio a revisar (docs/spec-premios-lattes.md, RF-14).
 */
class AwardToReviewVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private User $ana;

    private User $carla;

    private User $admin;

    private int $confirmedId;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        $this->ana = User::factory()->create(['name' => 'Ana Souza', 'type' => 'student', 'is_approved' => true]);
        $this->carla = User::factory()->create(['name' => 'Carla Mendes', 'type' => 'professor', 'is_approved' => true]);
        $this->admin = User::factory()->admin()->create(['type' => 'professor', 'is_approved' => true]);
        $category = AwardCategory::firstOrCreate(['name' => 'Best paper']);

        $this->confirmedId = $this->actingAs($this->carla)->postJson('/api/portal/awards', [
            'title' => 'Best Paper SBES',
            'winners' => [['user_id' => $this->carla->id, 'name' => 'Carla Mendes', 'recipient_type' => 'professor']],
            'year' => 2024,
            'scope' => 'national',
            'award_category_id' => $category->id,
            'description' => 'Melhor artigo do Simpósio Brasileiro de Engenharia de Software.',
        ])->assertCreated()->json('data.id');

        // A Ana entra no prêmio confirmado pela importação e ganha um prêmio a revisar.
        $this->actingAs($this->ana)->post('/api/portal/lattes-update', [
            'file' => UploadedFile::fake()->createWithContent('curriculo.xml', <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<CURRICULO-VITAE NUMERO-IDENTIFICADOR="1111" DATA-ATUALIZACAO="01022025" HORA-ATUALIZACAO="101010">
  <DADOS-GERAIS NOME-COMPLETO="Ana Souza">
    <PREMIOS-TITULOS>
      <PREMIO-TITULO NOME-DO-PREMIO-OU-TITULO="Best Paper SBES" NOME-DA-ENTIDADE-PROMOTORA="SBC" ANO-DA-PREMIACAO="2024" NOME-DO-PREMIO-OU-TITULO-INGLES=""/>
      <PREMIO-TITULO NOME-DO-PREMIO-OU-TITULO="Menção honrosa CTD" NOME-DA-ENTIDADE-PROMOTORA="SBC" ANO-DA-PREMIACAO="2023" NOME-DO-PREMIO-OU-TITULO-INGLES=""/>
    </PREMIOS-TITULOS>
  </DADOS-GERAIS>
</CURRICULO-VITAE>
XML),
        ], ['Accept' => 'application/json'])->assertCreated();
    }

    private function toReviewId(): int
    {
        return collect($this->actingAs($this->ana)->getJson('/api/portal/awards')->json('data'))
            ->firstWhere('status', 'to_review')['id'];
    }

    public function test_ca68_my_awards_bring_state_missing_fields_and_can_be_filtered(): void
    {
        $awards = collect($this->actingAs($this->ana)->getJson('/api/portal/awards')->assertOk()->json('data'));

        $toReview = $awards->firstWhere('status', 'to_review');
        $this->assertSame('Menção honrosa CTD', $toReview['title']);
        $this->assertSame(['category', 'scope'], $toReview['missing_fields']);

        $confirmed = $awards->firstWhere('id', $this->confirmedId);
        $this->assertSame('confirmed', $confirmed['status']);
        $this->assertSame([], $confirmed['missing_fields']);

        $this->actingAs($this->ana)->getJson('/api/portal/awards?status=to_review')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.status', 'to_review');
        $this->actingAs($this->ana)->getJson('/api/portal/awards?status=confirmed')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->confirmedId);
    }

    public function test_ca69_public_listing_never_shows_awards_to_review(): void
    {
        $ids = array_column($this->getJson('/api/public/awards')->assertOk()->json('data'), 'id');

        $this->assertSame([$this->confirmedId], $ids);
    }

    public function test_ca70_awards_to_review_do_not_count_in_dashboard(): void
    {
        $this->actingAs($this->admin)->getJson('/api/admin/awards-dashboard')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('years', [2024])
            ->assertJsonPath('by_recipient_type.student', 1)
            ->assertJsonPath('by_recipient_type.professor', 1)
            ->assertJsonPath('per_year', [['year' => 2024, 'total' => 1]])
            ->assertJsonPath('awards_by_student', [['name' => 'Ana Souza', 'total' => 1]]);

        $this->actingAs($this->admin)->getJson('/api/admin/awards-dashboard?years=2023')
            ->assertOk()
            ->assertJsonPath('total', 0)
            ->assertJsonPath('per_category', [])
            ->assertJsonPath('analysis_per_year', []);
    }

    public function test_ca71_admin_list_brings_state_and_source_and_filters_by_state(): void
    {
        $all = collect($this->actingAs($this->admin)->getJson('/api/admin/awards')->assertOk()->json('data'));
        $toReview = $all->firstWhere('status', 'to_review');
        $this->assertSame('lattes', $toReview['source']);
        $this->assertSame('Currículo Lattes', $toReview['source_label']);
        $this->assertCount(2, $all);

        $this->actingAs($this->admin)->getJson('/api/admin/awards?status=to_review')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $toReview['id']);
        $this->actingAs($this->admin)->getJson('/api/admin/awards?status=confirmed')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->confirmedId);
        $this->actingAs($this->admin)->getJson('/api/admin/awards?status=outro')
            ->assertUnprocessable()->assertJsonPath('errors.0.field', 'status');
    }

    public function test_ca72_counter_sums_awards_to_review_and_unacknowledged_inclusions(): void
    {
        $this->actingAs($this->ana)->getJson('/api/portal/awards/pending-count')
            ->assertOk()
            ->assertExactJson(['data' => ['to_review' => 1, 'inclusion_notices' => 1, 'total' => 2]]);

        $confirmed = collect($this->actingAs($this->ana)->getJson('/api/portal/awards')->json('data'))
            ->firstWhere('id', $this->confirmedId);
        $this->assertTrue($confirmed['inclusion_notice']);
        $this->assertFalse(collect($this->actingAs($this->ana)->getJson('/api/portal/awards')->json('data'))
            ->firstWhere('status', 'to_review')['inclusion_notice']);

        // A Carla cadastrou o prêmio à mão: não tem pendência.
        $this->actingAs($this->carla)->getJson('/api/portal/awards/pending-count')
            ->assertOk()->assertJsonPath('data.total', 0);
    }

    public function test_ca72_acknowledging_an_inclusion_decreases_the_counter(): void
    {
        $this->actingAs($this->ana)->postJson("/api/portal/awards/{$this->confirmedId}/acknowledge-inclusion")
            ->assertNoContent();

        $this->actingAs($this->ana)->getJson('/api/portal/awards/pending-count')
            ->assertOk()
            ->assertExactJson(['data' => ['to_review' => 1, 'inclusion_notices' => 0, 'total' => 1]]);
        $confirmed = collect($this->actingAs($this->ana)->getJson('/api/portal/awards')->json('data'))
            ->firstWhere('id', $this->confirmedId);
        $this->assertFalse($confirmed['inclusion_notice']);

        // Repetir a ciência não muda nada.
        $this->actingAs($this->ana)->postJson("/api/portal/awards/{$this->confirmedId}/acknowledge-inclusion")
            ->assertNoContent();
    }

    public function test_ca72_acknowledging_requires_being_involved(): void
    {
        $outsider = User::factory()->create(['type' => 'student', 'is_approved' => true]);

        $this->actingAs($outsider)->postJson("/api/portal/awards/{$this->confirmedId}/acknowledge-inclusion")
            ->assertForbidden()
            ->assertJsonStructure(['errors' => [['description']]]);
    }

    public function test_ca72_leaving_the_award_removes_its_inclusion_from_the_counter(): void
    {
        $this->actingAs($this->ana)->postJson("/api/portal/awards/{$this->confirmedId}/leave")->assertNoContent();

        $this->actingAs($this->ana)->getJson('/api/portal/awards/pending-count')
            ->assertOk()->assertJsonPath('data.inclusion_notices', 0);
    }

    public function test_ca72_counter_hides_awards_to_review_deleted(): void
    {
        $this->actingAs($this->ana)->deleteJson('/api/portal/awards/' . $this->toReviewId())->assertNoContent();

        $this->actingAs($this->ana)->getJson('/api/portal/awards/pending-count')
            ->assertOk()->assertJsonPath('data.to_review', 0);
    }
}
