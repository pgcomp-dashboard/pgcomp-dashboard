<?php

namespace Tests\Feature\Console;

use App\Enums\ProductionSource;
use App\Enums\PublisherType;
use App\Models\Production;
use App\Models\Publishers;
use App\Models\StratumQualis;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Correção da issue #356: muda Qualis e pontuação, então dry-run e produções manuais importam. */
class MergePendingPublishersCommandTest extends TestCase
{
    private Publishers $approved;

    private Publishers $pending;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $a1 = StratumQualis::factory()->create(['type' => PublisherType::CONFERENCE->value, 'code' => 'A1', 'score' => 50]);
        $this->approved = Publishers::create([
            'name' => 'International Conference on Autonomous Agents and Multiagent Systems',
            'publisher_type' => PublisherType::CONFERENCE->value,
            'stratum_qualis_id' => $a1->id,
            'is_approved' => true,
        ]);
        $this->pending = Publishers::create([
            'name' => '25th International Conference on Autonomous Agents and Multiagent Systems',
            'publisher_type' => PublisherType::CONFERENCE->value,
            'is_approved' => false,
        ]);
    }

    public function test_dry_run_changes_nothing(): void
    {
        $production = $this->production(ProductionSource::XML);

        $this->artisan('publishers:merge-pending')->assertSuccessful();

        $this->assertSame($this->pending->id, $production->fresh()->publisher_id);
        $this->assertModelExists($this->pending);
    }

    public function test_apply_moves_imported_productions_copies_qualis_and_keeps_manual_ones(): void
    {
        $imported = $this->production(ProductionSource::XML);
        $manual = $this->production(ProductionSource::MANUAL);

        $this->artisan('publishers:merge-pending --apply')->assertSuccessful();

        $imported->refresh();
        $this->assertSame($this->approved->id, $imported->publisher_id);
        $this->assertSame($this->approved->stratum_qualis_id, $imported->stratum_qualis_id);
        $this->assertSame(ProductionSource::XML, $imported->source);
        $this->assertSame($this->pending->id, $manual->fresh()->publisher_id);
        // A pendente fica porque ainda tem a produção manual.
        $this->assertModelExists($this->pending);
        $this->assertCount(1, Storage::disk('local')->files('publishers-merge'));
    }

    private function production(ProductionSource $source): Production
    {
        return Production::factory()->create([
            'publisher_id' => $this->pending->id,
            'publisher_type' => PublisherType::CONFERENCE->value,
            'source' => $source->value,
        ]);
    }
}
