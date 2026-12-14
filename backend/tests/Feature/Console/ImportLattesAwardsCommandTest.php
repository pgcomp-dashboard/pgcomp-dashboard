<?php

namespace Tests\Feature\Console;

use App\Models\User;
use App\Services\SystemFunctionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\BuildsLattesAwardsXml;
use Tests\TestCase;

/** Carga inicial dos prêmios a partir dos XMLs guardados (docs/spec-premios-lattes.md, RF-18). */
class ImportLattesAwardsCommandTest extends TestCase
{
    use BuildsLattesAwardsXml;
    use RefreshDatabase;

    private User $ana;

    private User $carla;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        $this->ana = $this->withStoredXml(
            User::factory()->create(['name' => 'Ana Souza', 'type' => 'student', 'is_approved' => true]),
            '1111111111111111',
            [$this->lattesItem('Menção Honrosa no CTD', 2023), $this->lattesItem('Best Paper SBES', 2024)],
        );
        $this->carla = $this->withStoredXml(
            User::factory()->create(['name' => 'Carla Mendes', 'type' => 'professor', 'is_approved' => true]),
            '2222222222222222',
            [$this->lattesItem('Best Paper SBES', 2024), $this->lattesItem('', 2024)],
        );
    }

    private function withStoredXml(User $user, string $lattesId, array $items): User
    {
        $path = "lattes-files/{$lattesId}.xml";
        Storage::put($path, $this->lattesXml($items, $lattesId, $user->name));
        $user->update(['lattes_xml_path' => $path]);

        return $user;
    }

    private function myAwards(User $user): array
    {
        return $this->actingAs($user)->getJson('/api/portal/awards')->assertOk()->json('data');
    }

    public function test_ca89_processes_every_stored_xml_with_owner_as_submitter_and_prints_summaries(): void
    {
        $this->artisan('awards:import-lattes')
            ->expectsOutputToContain('Ana Souza')
            ->expectsOutputToContain('Carla Mendes')
            ->expectsOutputToContain('Total: 2 criados a revisar, 0 vinculados, 1 acrescentados, 0 já existentes, 1 ignorados.')
            ->assertSuccessful();

        $ana = $this->myAwards($this->ana);
        $this->assertCount(2, $ana);
        $this->assertSame(['to_review'], array_values(array_unique(array_column($ana, 'status'))));
        $this->assertSame([$this->ana->id], array_values(array_unique(array_column(array_column($ana, 'submitted_by'), 'id'))));

        $carla = $this->myAwards($this->carla);
        $this->assertCount(1, $carla);
        $this->assertSame('Best Paper SBES', $carla[0]['title']);
    }

    public function test_ca90_running_again_creates_changes_and_deletes_nothing(): void
    {
        $this->artisan('awards:import-lattes')->assertSuccessful();
        $before = [$this->myAwards($this->ana), $this->myAwards($this->carla)];

        $this->artisan('awards:import-lattes')
            ->expectsOutputToContain('Total: 0 criados a revisar, 0 vinculados, 0 acrescentados, 3 já existentes, 1 ignorados.')
            ->assertSuccessful();

        $this->assertSame($before, [$this->myAwards($this->ana), $this->myAwards($this->carla)]);
    }

    public function test_ca91_missing_or_invalid_file_is_listed_with_reason_and_others_are_processed(): void
    {
        $missing = User::factory()->create(['name' => 'Bruno Lima', 'type' => 'professor', 'is_approved' => true, 'lattes_xml_path' => 'lattes-files/sumiu.xml']);
        $invalid = User::factory()->create(['name' => 'Dora Reis', 'type' => 'student', 'lattes_xml_path' => 'lattes-files/ruim.xml']);
        Storage::put('lattes-files/ruim.xml', 'isto não é um XML');

        $this->artisan('awards:import-lattes')
            ->expectsOutputToContain('Arquivo ausente')
            ->expectsOutputToContain('Arquivo inválido')
            ->expectsOutputToContain('2 usuário(s) processado(s), 2 com arquivo ausente ou inválido.')
            ->assertSuccessful();

        $this->assertCount(2, $this->myAwards($this->ana));
        $this->assertSame([], $this->myAwards($missing));
        $this->assertSame([], $this->myAwards($invalid));
    }

    public function test_ca92_processes_student_xml_even_with_student_upload_disabled(): void
    {
        app(SystemFunctionService::class)->setLattesXmlUploadEnabled(false);

        $this->artisan('awards:import-lattes')->assertSuccessful();

        $this->assertCount(2, $this->myAwards($this->ana));
    }
}
