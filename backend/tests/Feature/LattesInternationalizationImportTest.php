<?php

namespace Tests\Feature;

use App\Enums\UserType;
use App\Models\InternationalizationAction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LattesInternationalizationImportTest extends TestCase
{
    use RefreshDatabase;

    private function curriculum(bool $zip = false): UploadedFile
    {
        $xml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<CURRICULO-VITAE NUMERO-IDENTIFICADOR="1111111111111111" DATA-ATUALIZACAO="01022025" HORA-ATUALIZACAO="101010">
  <DADOS-GERAIS NOME-COMPLETO="Pessoa de Teste"/>
  <PRODUCAO-TECNICA>
    <DEMAIS-TIPOS-DE-PRODUCAO-TECNICA>
      <APRESENTACAO-DE-TRABALHO>
        <DADOS-BASICOS-DA-APRESENTACAO-DE-TRABALHO NATUREZA="CONFERENCIA" TITULO="Palestra técnica" ANO="2023" PAIS="Portugal"/>
        <DETALHAMENTO-DA-APRESENTACAO-DE-TRABALHO NOME-DO-EVENTO="Fórum científico" INSTITUICAO-PROMOTORA="Instituto de Teste"/>
      </APRESENTACAO-DE-TRABALHO>
    </DEMAIS-TIPOS-DE-PRODUCAO-TECNICA>
  </PRODUCAO-TECNICA>
  <DADOS-COMPLEMENTARES>
    <PARTICIPACAO-EM-EVENTOS-CONGRESSOS>
      <PARTICIPACAO-EM-CONGRESSO>
        <DADOS-BASICOS-DA-PARTICIPACAO-EM-CONGRESSO TIPO-PARTICIPACAO="Apresentação oral" FORMA-PARTICIPACAO="Participante" TITULO="Apresentação no Brasil" ANO="2024" PAIS="Brasil" HOME-PAGE-DO-TRABALHO="https://example.test/congresso"/>
        <DETALHAMENTO-DA-PARTICIPACAO-EM-CONGRESSO NOME-DO-EVENTO="Congresso de Computação" NOME-DO-EVENTO-INGLES="International Computing Congress" CIDADE-DO-EVENTO="Salvador"/>
      </PARTICIPACAO-EM-CONGRESSO>
      <PARTICIPACAO-EM-CONGRESSO>
        <DADOS-BASICOS-DA-PARTICIPACAO-EM-CONGRESSO TIPO-PARTICIPACAO="Apresentação oral" TITULO="Apresentação nacional" ANO="2024" PAIS="Brasil"/>
        <DETALHAMENTO-DA-PARTICIPACAO-EM-CONGRESSO NOME-DO-EVENTO="Congresso Brasileiro"/>
      </PARTICIPACAO-EM-CONGRESSO>
      <PARTICIPACAO-EM-CONGRESSO>
        <DADOS-BASICOS-DA-PARTICIPACAO-EM-CONGRESSO TIPO-PARTICIPACAO="Poster / Painel" TITULO="Pôster no exterior" ANO="2024" PAIS="Portugal"/>
        <DETALHAMENTO-DA-PARTICIPACAO-EM-CONGRESSO NOME-DO-EVENTO="Congresso Internacional"/>
      </PARTICIPACAO-EM-CONGRESSO>
      <PARTICIPACAO-EM-CONGRESSO>
        <DADOS-BASICOS-DA-PARTICIPACAO-EM-CONGRESSO TIPO-PARTICIPACAO="Apresentação oral" FORMA-PARTICIPACAO="Ouvinte" TITULO="Participação como ouvinte" ANO="2024" PAIS="Portugal"/>
        <DETALHAMENTO-DA-PARTICIPACAO-EM-CONGRESSO NOME-DO-EVENTO="Congresso Internacional"/>
      </PARTICIPACAO-EM-CONGRESSO>
    </PARTICIPACAO-EM-EVENTOS-CONGRESSOS>
  </DADOS-COMPLEMENTARES>
</CURRICULO-VITAE>
XML;

        if (! $zip) {
            return UploadedFile::fake()->createWithContent('curriculo.xml', $xml);
        }

        $file = UploadedFile::fake()->create('curriculo.zip');
        $archive = new \ZipArchive;
        $archive->open($file->getPathname(), \ZipArchive::OVERWRITE);
        $archive->addFromString('curriculo.xml', $xml);
        $archive->close();

        return $file;
    }

    public function test_imports_talks_from_a_curriculum_through_the_portal(): void
    {
        Storage::fake();
        $owner = User::factory()->create(['type' => UserType::PROFESSOR, 'is_approved' => true, 'siape' => 1234567]);

        $this->actingAs($owner)->post('/api/portal/lattes-update', ['file' => $this->curriculum()], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('internationalization_summary', ['created' => 2, 'already_existing' => 0]);

        $this->getJson('/api/portal/internationalization-actions')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.period_year', 2024)
            ->assertJsonPath('data.0.start_date', null)
            ->assertJsonPath('data.0.end_date', null)
            ->assertJsonPath('data.0.country', 'Brasil')
            ->assertJsonPath('data.0.url', 'https://example.test/congresso')
            ->assertJsonPath('data.0.category_name', 'Palestra em evento internacional')
            ->assertJsonPath('data.1.institution', 'Instituto de Teste');

        $this->getJson('/api/public/internationalization-actions')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.period_year', 2024)
            ->assertJsonMissingPath('data.0.registration_number')
            ->assertJsonMissingPath('data.0.lattes_import_key');
    }

    public function test_admin_can_import_a_zip_for_its_owner_and_reuploads_preserve_edits(): void
    {
        Storage::fake();
        $admin = User::factory()->admin()->create(['is_approved' => true]);
        $owner = User::factory()->create(['type' => UserType::PROFESSOR, 'is_approved' => true]);
        $endpoint = "/api/admin/lattes-update/{$owner->id}";

        $this->actingAs($admin)->post($endpoint, ['file' => $this->curriculum(zip: true)], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('internationalization_summary.created', 2);

        $action = InternationalizationAction::where('user_id', $owner->id)->where('period_year', 2024)->firstOrFail();
        $data = [
            'category_id' => $action->category_id,
            'full_name' => $owner->name,
            'registration_number' => '',
            'level' => 'professor',
            'course' => 'professor',
            'lattes_status' => 'registered',
            'description' => 'Descrição editada manualmente',
        ];

        $this->postJson("/api/admin/internationalization-actions/{$action->id}", $data + ['period_year' => 2024])
            ->assertOk()->assertJsonPath('data.period_year', 2024)->assertJsonPath('data.start_date', null);

        $this->postJson("/api/admin/internationalization-actions/{$action->id}", $data + [
            'start_date' => '2024-07-12',
            'end_date' => '2024-07-15',
        ])->assertOk()->assertJsonPath('data.period_year', null)->assertJsonPath('data.start_date', '2024-07-12');

        $this->post($endpoint, ['file' => $this->curriculum()], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('internationalization_summary', ['created' => 0, 'already_existing' => 2]);
        $this->assertDatabaseCount('internationalization_actions', 2);
        $this->assertDatabaseHas('internationalization_actions', [
            'id' => $action->id,
            'user_id' => $owner->id,
            'description' => 'Descrição editada manualmente',
            'start_date' => '2024-07-12',
        ]);
        $this->getJson('/api/admin/internationalization-dashboard?year=2023')->assertOk()->assertJsonPath('total', 1);
    }
}
