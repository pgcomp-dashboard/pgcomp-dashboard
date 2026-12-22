<?php

namespace Tests\Feature;

use App\Domain\Lattes\LattesUploadErrors;
use App\Models\Production;
use App\Models\User;
use App\Services\LattesAwardImporter;
use App\Services\LattesInternationalizationImporter;
use App\Services\ProjectService;
use Exception;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Falhas internas no envio do Lattes (aqui, a tabela que faltava no banco de produção):
 * quem enviou lê o que aconteceu sem ver SQL, tabela ou host do banco, e nada fica pela metade.
 */
class LattesUploadFailureMessageTest extends TestCase
{
    use RefreshDatabase;

    private const CURRICULUM = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<CURRICULO-VITAE NUMERO-IDENTIFICADOR="6271096128174325" DATA-ATUALIZACAO="01022025" HORA-ATUALIZACAO="101010">
  <DADOS-GERAIS NOME-COMPLETO="Ana Souza">
    <PREMIOS-TITULOS>
      <PREMIO-TITULO NOME-DO-PREMIO-OU-TITULO="Prêmio CTD" NOME-DA-ENTIDADE-PROMOTORA="SBC" ANO-DA-PREMIACAO="2000" NOME-DO-PREMIO-OU-TITULO-INGLES=""/>
    </PREMIOS-TITULOS>
  </DADOS-GERAIS>
</CURRICULO-VITAE>
XML;

    private User $ana;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        $this->ana = User::factory()->create(['name' => 'Ana Souza', 'type' => 'student', 'is_approved' => true]);
    }

    private function missingTable(): QueryException
    {
        return new QueryException(
            'mysql',
            'select exists(select * from `lattes_award_items` where `user_id` = ?) as `exists`',
            [$this->ana->id],
            new Exception("SQLSTATE[42S02]: Base table or view not found: 1146 Table 'dashboard_pgcomp_api.lattes_award_items' doesn't exist"),
        );
    }

    private function failAwardImport(): void
    {
        $this->mock(LattesAwardImporter::class, function ($mock) {
            $mock->shouldReceive('importFromFile')->andThrow($this->missingTable());
            $mock->shouldReceive('import')->andThrow($this->missingTable());
        });
    }

    private function assertHidesInternals(TestResponse $response): void
    {
        $this->assertStringNotContainsString('lattes_award_items', $response->getContent());
        $this->assertStringNotContainsString('SQLSTATE', $response->getContent());
    }

    private function send(string $uri, string $field = 'file', ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->ana)->post(
            $uri,
            [$field => UploadedFile::fake()->createWithContent('curriculo.xml', self::CURRICULUM)],
            ['Accept' => 'application/json'],
        );
    }

    public function test_award_failure_on_productions_upload_keeps_the_rest_and_warns(): void
    {
        $this->failAwardImport();

        $response = $this->send('/api/portal/lattes-update')
            ->assertCreated()
            ->assertJsonPath('awards_summary', null)
            ->assertJsonPath('awards_error', LattesUploadErrors::AWARDS_FAILED);

        $this->assertHidesInternals($response);
        $this->assertNotNull($this->ana->fresh()->lattes_xml_path);
    }

    public function test_internationalization_failure_keeps_productions_and_awards_and_warns(): void
    {
        $this->mock(LattesInternationalizationImporter::class, fn ($mock) => $mock->shouldReceive('importFromFile')->andThrow($this->missingTable()));

        $response = $this->send('/api/portal/lattes-update')
            ->assertCreated()
            ->assertJsonPath('awards_summary.created_to_review', 1)
            ->assertJsonPath('internationalization_summary', null)
            ->assertJsonPath('internationalization_review_summary', null)
            ->assertJsonPath('internationalization_error', LattesUploadErrors::INTERNATIONALIZATION_FAILED)
            ->assertJsonMissingPath('awards_error');

        $this->assertHidesInternals($response);
    }

    public function test_award_failure_on_upload_by_an_admin_keeps_the_rest_and_warns(): void
    {
        $this->failAwardImport();

        $this->send("/api/admin/lattes-update/{$this->ana->id}", as: User::factory()->admin()->create())
            ->assertCreated()
            ->assertJsonPath('awards_error', LattesUploadErrors::AWARDS_FAILED);
    }

    public function test_failure_before_the_awards_changes_nothing(): void
    {
        $kept = Production::factory()->create(['title' => 'Artigo que já estava']);
        $this->ana->writerOf()->attach($kept->id);
        // Falha depois de as produções antigas terem sido apagadas e antes dos prêmios.
        $this->mock(ProjectService::class, fn ($mock) => $mock->shouldReceive('importFromLattes')->andThrow($this->missingTable()));

        $response = $this->send('/api/portal/lattes-update')
            ->assertStatus(500)
            ->assertJsonPath('error', LattesUploadErrors::IMPORT_FAILED);

        $this->assertHidesInternals($response);
        $this->assertSame([$kept->id], $this->ana->writerOf()->pluck('productions.id')->all());
        $this->assertNull($this->ana->fresh()->lattes_xml_path);
        $this->assertSame([], Storage::allFiles('lattes-files'));
    }

    public function test_upload_on_awards_hides_the_internal_error_and_drops_the_file(): void
    {
        $this->failAwardImport();

        $response = $this->send('/api/portal/awards', 'lattes')
            ->assertStatus(500)
            ->assertJsonPath('error', LattesUploadErrors::IMPORT_FAILED);

        $this->assertHidesInternals($response);
        $this->assertSame([], Storage::allFiles('lattes-award-uploads'));
    }

    public function test_unreadable_file_on_projects_import_is_rejected_on_the_file_field(): void
    {
        $response = $this->actingAs(User::factory()->admin()->create())->post("/api/admin/professors/{$this->ana->id}/projects/import-lattes", [
            'file' => UploadedFile::fake()->createWithContent('curriculo.xml', '<?xml version="1.0"?><CURRICULO-VITAE><DADOS'),
        ], ['Accept' => 'application/json'])->assertUnprocessable();

        $this->assertSame([['description' => LattesUploadErrors::UNREADABLE_FILE, 'field' => 'file']], $response->json('errors'));
    }
}
