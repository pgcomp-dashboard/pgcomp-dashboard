<?php

namespace Tests\Feature;

use App\Models\AwardCategory;
use App\Models\User;
use App\Services\SystemFunctionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Cadastro manual e envio do Lattes pela página de prêmios usam o mesmo endpoint,
 * POST /api/portal/awards: com o campo "lattes", só os prêmios do currículo são importados.
 */
class AwardSubmissionEndpointTest extends TestCase
{
    use RefreshDatabase;

    private User $ana;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        $this->ana = User::factory()->create(['name' => 'Ana Souza', 'type' => 'student', 'is_approved' => true]);
        AwardCategory::firstOrCreate(['name' => 'Best paper']);
    }

    private function curriculum(string $title): string
    {
        return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<CURRICULO-VITAE NUMERO-IDENTIFICADOR="1111111111111111" DATA-ATUALIZACAO="01022025" HORA-ATUALIZACAO="101010">
  <DADOS-GERAIS NOME-COMPLETO="Ana Souza">
    <PREMIOS-TITULOS>
      <PREMIO-TITULO NOME-DO-PREMIO-OU-TITULO="{$title}" NOME-DA-ENTIDADE-PROMOTORA="SBC" ANO-DA-PREMIACAO="2024" NOME-DO-PREMIO-OU-TITULO-INGLES=""/>
    </PREMIOS-TITULOS>
  </DADOS-GERAIS>
</CURRICULO-VITAE>
XML;
    }

    private function sendLattes(string $contents, string $name = 'curriculo.xml'): TestResponse
    {
        return $this->actingAs($this->ana)->post('/api/portal/awards', [
            'lattes' => UploadedFile::fake()->createWithContent($name, $contents),
        ], ['Accept' => 'application/json']);
    }

    private function sendForm(): TestResponse
    {
        return $this->actingAs($this->ana)->postJson('/api/portal/awards', [
            'title' => 'Prêmio manual',
            'winners' => [['user_id' => $this->ana->id, 'name' => $this->ana->name, 'recipient_type' => 'student']],
            'year' => 2024,
            'scope' => 'national',
            'award_category_id' => AwardCategory::where('name', 'Best paper')->value('id'),
            'description' => 'Prêmio cadastrado pelo formulário.',
        ]);
    }

    private function myAwardTitles(): array
    {
        $awards = $this->actingAs($this->ana)->getJson('/api/portal/awards')->assertOk()->json('data');

        return array_column($awards, 'title');
    }

    public function test_lattes_file_imports_the_awards_and_returns_the_summary(): void
    {
        $this->sendLattes($this->curriculum('Menção Honrosa no CTD'))
            ->assertCreated()
            ->assertJsonPath('awards_summary.created_to_review', 1)
            ->assertJsonPath('awards_summary.ignored', 0);

        $this->assertSame(['Menção Honrosa no CTD'], $this->myAwardTitles());
    }

    public function test_lattes_file_does_not_replace_the_stored_curriculum_nor_keep_the_file(): void
    {
        $this->sendLattes($this->curriculum('Menção Honrosa no CTD'))->assertCreated();

        $this->assertNull($this->ana->fresh()->lattes_xml_path);
        $this->assertSame([], Storage::allFiles());
    }

    public function test_form_on_the_same_endpoint_still_creates_a_manual_award(): void
    {
        $this->sendForm()->assertCreated()->assertJsonPath('data.source', 'manual');

        $this->assertSame(['Prêmio manual'], $this->myAwardTitles());
    }

    public function test_invalid_lattes_file_is_rejected_on_the_lattes_field(): void
    {
        foreach (['isto não é um currículo', '<?xml version="1.0" encoding="UTF-8"?><CURRICULO-VITAE><DADOS'] as $contents) {
            $response = $this->sendLattes($contents)->assertUnprocessable();

            $this->assertSame(['lattes'], array_column($response->json('errors'), 'field'));
        }
        $this->assertSame([], $this->myAwardTitles());
        $this->assertSame([], Storage::allFiles());
    }

    public function test_student_with_upload_disabled_can_send_neither_lattes_nor_form(): void
    {
        app(SystemFunctionService::class)->setLattesXmlUploadEnabled(false);

        $this->sendLattes($this->curriculum('Menção Honrosa no CTD'))->assertForbidden();
        $this->sendForm()
            ->assertForbidden()
            ->assertJsonPath('errors.0.description', 'Não é possível enviar prêmios agora, a função foi desabilitada');

        $this->assertSame([], $this->myAwardTitles());
    }

    public function test_professor_with_upload_disabled_still_sends_both(): void
    {
        app(SystemFunctionService::class)->setLattesXmlUploadEnabled(false);
        $carla = User::factory()->create(['name' => 'Carla Mendes', 'type' => 'professor', 'is_approved' => true]);

        $this->actingAs($carla)->post('/api/portal/awards', [
            'lattes' => UploadedFile::fake()->createWithContent('curriculo.xml', $this->curriculum('Prêmio CAPES')),
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->actingAs($carla)->postJson('/api/portal/awards', [
            'title' => 'Prêmio manual da docente',
            'winners' => [['user_id' => $carla->id, 'name' => $carla->name, 'recipient_type' => 'professor']],
            'year' => 2024,
            'scope' => 'national',
            'award_category_id' => AwardCategory::where('name', 'Best paper')->value('id'),
            'description' => 'Prêmio cadastrado pelo formulário.',
        ])->assertCreated();
    }

    public function test_student_with_upload_disabled_can_still_edit_an_existing_award(): void
    {
        $id = $this->sendForm()->assertCreated()->json('data.id');
        app(SystemFunctionService::class)->setLattesXmlUploadEnabled(false);

        $this->actingAs($this->ana)->postJson("/api/portal/awards/{$id}", [
            'title' => 'Prêmio manual editado',
            'winners' => [['user_id' => $this->ana->id, 'name' => $this->ana->name, 'recipient_type' => 'student']],
            'year' => 2024,
            'scope' => 'national',
            'award_category_id' => AwardCategory::where('name', 'Best paper')->value('id'),
            'description' => 'Prêmio cadastrado pelo formulário.',
        ])->assertOk();
    }
}
