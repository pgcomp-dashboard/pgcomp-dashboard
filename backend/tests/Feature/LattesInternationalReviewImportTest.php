<?php

namespace Tests\Feature;

use App\Enums\UserType;
use App\Models\InternationalizationAction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LattesInternationalReviewImportTest extends TestCase
{
    use RefreshDatabase;

    private function curriculum(): UploadedFile
    {
        $xml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<CURRICULO-VITAE NUMERO-IDENTIFICADOR="1111111111111111" DATA-ATUALIZACAO="01022025" HORA-ATUALIZACAO="101010">
  <DADOS-GERAIS NOME-COMPLETO="Pessoa de Teste">
    <ATUACOES-PROFISSIONAIS>
      <ATUACAO-PROFISSIONAL NOME-INSTITUICAO="Periódico de Teste">
        <VINCULOS OUTRO-ENQUADRAMENTO-FUNCIONAL-INFORMADO="Revisor de periódico" ANO-INICIO="2020" MES-INICIO="6"/>
        <VINCULOS OUTRO-VINCULO-INFORMADO="Revisor de projeto de fomento" ANO-INICIO="2022"/>
      </ATUACAO-PROFISSIONAL>
      <ATUACAO-PROFISSIONAL NOME-INSTITUICAO="Trilha de Teste do Simpósio">
        <VINCULOS OUTRO-VINCULO-INFORMADO="Revisor de periódico" ANO-INICIO="2022" MES-INICIO="9" ANO-FIM="2023" MES-FIM="2"/>
      </ATUACAO-PROFISSIONAL>
      <ATUACAO-PROFISSIONAL NOME-INSTITUICAO="English-Sounding Journal">
        <VINCULOS OUTRO-VINCULO-INFORMADO="Revisor de periódico" ANO-INICIO="2021"/>
      </ATUACAO-PROFISSIONAL>
    </ATUACOES-PROFISSIONAIS>
  </DADOS-GERAIS>
  <PRODUCAO-TECNICA>
    <TRABALHO-TECNICO>
      <DADOS-BASICOS-DO-TRABALHO-TECNICO TITULO-DO-TRABALHO-TECNICO="Membro do Comitê de Programa. Workshop de Teste" ANO="2024" PAIS="Portugal"/>
    </TRABALHO-TECNICO>
    <TRABALHO-TECNICO>
      <DADOS-BASICOS-DO-TRABALHO-TECNICO TITULO-DO-TRABALHO-TECNICO="Parecerista. Simpósio Internacional de Teste" ANO="2025" PAIS="Brasil"/>
    </TRABALHO-TECNICO>
    <TRABALHO-TECNICO>
      <DADOS-BASICOS-DO-TRABALHO-TECNICO TITULO-DO-TRABALHO-TECNICO="Membro do Comitê de Programa. Congresso Nacional de Teste" ANO="2024" PAIS="Brasil"/>
    </TRABALHO-TECNICO>
    <TRABALHO-TECNICO>
      <DADOS-BASICOS-DO-TRABALHO-TECNICO TITULO-DO-TRABALHO-TECNICO="Organizador. Congresso Internacional de Teste" ANO="2024" PAIS="Portugal"/>
    </TRABALHO-TECNICO>
  </PRODUCAO-TECNICA>
</CURRICULO-VITAE>
XML;

        return UploadedFile::fake()->createWithContent('revisoes.xml', $xml);
    }

    public function test_imports_conference_and_journal_reviews_and_keeps_existing_records_on_reupload(): void
    {
        Storage::fake();
        config([
            'lattes-review-venues.conference.Simpósio de Teste' => ['Trilha de Teste do Simpósio'],
            'lattes-review-venues.journal.Periódico de Teste' => [],
        ]);
        $owner = User::factory()->create(['type' => UserType::PROFESSOR, 'is_approved' => true]);
        $admin = User::factory()->admin()->create(['is_approved' => true]);

        $this->actingAs($owner)->post('/api/portal/lattes-update', ['file' => $this->curriculum()], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('internationalization_review_summary', ['created' => 4, 'already_existing' => 0])
            ->assertJsonPath('internationalization_summary.created', 0);

        $this->getJson('/api/portal/internationalization-actions')->assertOk()
            ->assertJsonCount(4, 'data')
            ->assertJsonPath('data.0.country', 'Brasil')
            ->assertJsonPath('data.0.category_name', 'Revisão de conferência internacional')
            ->assertJsonPath('data.1.period_year', 2024)
            ->assertJsonPath('data.2.category_name', 'Revisão de conferência internacional')
            ->assertJsonPath('data.2.description', 'Simpósio de Teste · 09/2022 a 02/2023')
            ->assertJsonPath('data.3.category_name', 'Revisão de periódico internacional')
            ->assertJsonPath('data.3.description', 'Periódico de Teste · Revisor de periódico · Início em 06/2020');

        $review = InternationalizationAction::where('institution', 'Periódico de Teste')->firstOrFail();
        $review->update(['description' => 'Descrição revisada manualmente no portal.']);

        $this->actingAs($admin)->post("/api/admin/lattes-update/{$owner->id}", ['file' => $this->curriculum()], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('internationalization_review_summary', ['created' => 0, 'already_existing' => 4]);

        $this->assertDatabaseCount('internationalization_actions', 4);
        $this->assertDatabaseHas('internationalization_actions', [
            'id' => $review->id,
            'user_id' => $owner->id,
            'description' => 'Descrição revisada manualmente no portal.',
        ]);
        $this->assertFalse(InternationalizationAction::where('user_id', $admin->id)->exists());
    }
}
