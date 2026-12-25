<?php

namespace Tests\Feature;

use App\Models\Award;
use App\Models\AwardCategory;
use App\Models\AwardGrantor;
use App\Models\User;
use App\Services\SystemFunctionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Importar prêmios no envio do Lattes (docs/spec-premios-lattes.md, RF-13).
 * Verifica pelo que a API devolve: o resumo do envio e o que cada pessoa vê nos prêmios.
 */
class AwardLattesImportTest extends TestCase
{
    use RefreshDatabase;

    private User $ana;

    private User $carla;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        $this->ana = User::factory()->create(['name' => 'Ana Souza', 'type' => 'student', 'is_approved' => true]);
        $this->carla = User::factory()->create(['name' => 'Carla Mendes', 'type' => 'professor', 'is_approved' => true]);
        AwardCategory::firstOrCreate(['name' => 'Best paper']);
    }

    /** @param list<array<string, string>> $items atributos de PREMIO-TITULO */
    private function xml(array $items, string $lattesId = '1111111111111111', string $name = 'Ana Souza'): string
    {
        $awards = implode("\n", array_map(function (array $item) {
            $attrs = array_merge([
                'NOME-DO-PREMIO-OU-TITULO' => '',
                'NOME-DA-ENTIDADE-PROMOTORA' => '',
                'ANO-DA-PREMIACAO' => '',
                'NOME-DO-PREMIO-OU-TITULO-INGLES' => '',
            ], $item);

            return '<PREMIO-TITULO ' . implode(' ', array_map(
                fn ($k, $v) => $k . '="' . htmlspecialchars($v, ENT_QUOTES | ENT_XML1) . '"',
                array_keys($attrs),
                $attrs,
            )) . '/>';
        }, $items));

        return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<CURRICULO-VITAE NUMERO-IDENTIFICADOR="{$lattesId}" DATA-ATUALIZACAO="01022025" HORA-ATUALIZACAO="101010">
  <DADOS-GERAIS NOME-COMPLETO="{$name}">
    <PREMIOS-TITULOS>
      {$awards}
    </PREMIOS-TITULOS>
  </DADOS-GERAIS>
</CURRICULO-VITAE>
XML;
    }

    private function item(string $title, int|string $year = 2024, string $promoter = 'SBC', string $english = ''): array
    {
        return [
            'NOME-DO-PREMIO-OU-TITULO' => $title,
            'ANO-DA-PREMIACAO' => (string) $year,
            'NOME-DA-ENTIDADE-PROMOTORA' => $promoter,
            'NOME-DO-PREMIO-OU-TITULO-INGLES' => $english,
        ];
    }

    private function upload(User $as, string $xml): TestResponse
    {
        return $this->actingAs($as)->post('/api/portal/lattes-update', [
            'file' => UploadedFile::fake()->createWithContent('curriculo.xml', $xml),
        ], ['Accept' => 'application/json']);
    }

    private function myAwards(User $user): array
    {
        return $this->actingAs($user)->getJson('/api/portal/awards')->assertOk()->json('data');
    }

    private function summary(int $created = 0, int $linked = 0, int $added = 0, int $existing = 0, int $ignored = 0): array
    {
        return [
            'created_to_review' => $created,
            'linked' => $linked,
            'added' => $added,
            'already_existing' => $existing,
            'ignored' => $ignored,
        ];
    }

    private function link(User $user): array
    {
        return ['user_id' => $user->id, 'name' => $user->name, 'recipient_type' => $user->type->value];
    }

    /** Prêmio confirmado cadastrado à mão pela Carla. */
    private function manualAward(array $winners, array $overrides = []): int
    {
        return $this->actingAs($this->carla)->postJson('/api/portal/awards', array_merge([
            'title' => 'Best Paper SBES',
            'winners' => $winners,
            'year' => 2024,
            'scope' => 'national',
            'award_category_id' => AwardCategory::where('name', 'Best paper')->value('id'),
            'description' => 'Melhor artigo do Simpósio Brasileiro de Engenharia de Software.',
            'confirm_similar' => true,
        ], $overrides))->assertCreated()->json('data.id');
    }

    public function test_ca56_unmatched_item_becomes_award_to_review(): void
    {
        $this->upload($this->ana, $this->xml([$this->item('Menção Honrosa no CTD', 2023, 'Sociedade Brasileira de Computação')]))
            ->assertCreated()
            ->assertJsonPath('awards_summary', $this->summary(created: 1))
            ->assertJsonStructure(['data' => ['productions']]);

        $awards = $this->myAwards($this->ana);
        $this->assertCount(1, $awards);
        $award = $awards[0];
        $this->assertSame('Menção Honrosa no CTD', $award['title']);
        $this->assertSame(2023, $award['year']);
        $this->assertSame('Concedido por Sociedade Brasileira de Computação.', $award['description']);
        $this->assertNull($award['category_id']);
        $this->assertNull($award['scope']);
        $this->assertSame('lattes', $award['source']);
        $this->assertSame('to_review', $award['status']);
        $this->assertSame(['category', 'scope'], $award['missing_fields']);
        $this->assertSame($this->ana->id, $award['submitted_by']['id']);
        $this->assertSame([$this->link($this->ana)], array_map(
            fn ($w) => array_intersect_key($w, array_flip(['user_id', 'name', 'recipient_type'])),
            $award['winners'],
        ));
    }

    public function test_ca56_english_name_is_used_when_portuguese_is_empty(): void
    {
        $this->upload($this->ana, $this->xml([$this->item('', 2024, 'IEEE', 'Best Student Paper')]))
            ->assertJsonPath('awards_summary.created_to_review', 1);

        $this->assertSame('Best Student Paper', $this->myAwards($this->ana)[0]['title']);
    }

    public function test_ca56_upload_by_admin_on_behalf_keeps_owner_as_submitter(): void
    {
        $admin = User::factory()->admin()->create(['type' => 'professor', 'is_approved' => true]);

        $this->actingAs($admin)->post("/api/admin/lattes-update/{$this->carla->id}", [
            'file' => UploadedFile::fake()->createWithContent('curriculo.xml', $this->xml([$this->item('Prêmio Jovem Pesquisador')], '2222', 'Carla Mendes')),
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('awards_summary', $this->summary(created: 1));

        $award = $this->myAwards($this->carla)[0];
        $this->assertSame($this->carla->id, $award['submitted_by']['id']);
        $this->assertSame($this->carla->id, $award['winners'][0]['user_id']);
        $this->assertSame([], $this->myAwards($admin));
    }

    public function test_ca57_unlinked_winner_with_owner_name_is_linked_regardless_of_type(): void
    {
        $id = $this->manualAward([$this->link($this->carla), ['name' => 'ANA  SOUZA', 'recipient_type' => 'professor']]);

        $this->upload($this->ana, $this->xml([$this->item('best paper sbes')]))
            ->assertJsonPath('awards_summary', $this->summary(linked: 1));

        $awards = $this->myAwards($this->ana);
        $this->assertCount(1, $awards);
        $this->assertSame($id, $awards[0]['id']);
        $this->assertSame('confirmed', $awards[0]['status']);
        $this->assertSame('Best Paper SBES', $awards[0]['title']);
        $ana = collect($awards[0]['winners'])->firstWhere('user_id', $this->ana->id);
        $this->assertSame('professor', $ana['recipient_type']);
        $this->assertCount(2, $awards[0]['winners']);
    }

    public function test_ca58_owner_is_added_to_matching_award_and_award_keeps_state(): void
    {
        $id = $this->manualAward([$this->link($this->carla)]);

        $this->upload($this->ana, $this->xml([$this->item('Best Paper SBES')]))
            ->assertJsonPath('awards_summary', $this->summary(added: 1));

        $award = collect($this->myAwards($this->ana))->firstWhere('id', $id);
        $this->assertSame('confirmed', $award['status']);
        $this->assertSame($this->carla->id, $award['submitted_by']['id']);
        $this->assertEqualsCanonicalizing(
            [$this->link($this->carla), $this->link($this->ana)],
            array_map(fn ($w) => array_intersect_key($w, array_flip(['user_id', 'name', 'recipient_type'])), $award['winners']),
        );
    }

    public function test_ca59_owner_already_linked_in_one_of_several_matches_counts_as_existing(): void
    {
        $this->manualAward([$this->link($this->carla), $this->link($this->ana)]);
        $this->manualAward([$this->link($this->carla)]);

        $this->upload($this->ana, $this->xml([$this->item('Best Paper SBES')]))
            ->assertJsonPath('awards_summary', $this->summary(existing: 1));

        $this->assertCount(1, $this->myAwards($this->ana));
    }

    public function test_ca59_owner_already_linked_counts_as_existing_and_nothing_changes(): void
    {
        $id = $this->manualAward([$this->link($this->carla), $this->link($this->ana)]);
        $before = collect($this->myAwards($this->ana))->firstWhere('id', $id);

        $this->upload($this->ana, $this->xml([$this->item('Best Paper SBES')]))
            ->assertJsonPath('awards_summary', $this->summary(existing: 1));

        $after = collect($this->myAwards($this->ana))->firstWhere('id', $id);
        $this->assertSame($before['winners'], $after['winners']);
        $this->assertCount(1, $this->myAwards($this->ana));
    }

    public function test_ca60_item_matching_more_than_one_award_becomes_award_to_review_and_changes_none(): void
    {
        $first = $this->manualAward([$this->link($this->carla)]);
        $second = $this->manualAward([$this->link($this->carla), ['name' => 'Bruno Lima', 'recipient_type' => 'student']]);
        $admin = User::factory()->admin()->create(['type' => 'professor', 'is_approved' => true]);
        $before = $this->actingAs($admin)->getJson('/api/admin/awards')->json('data');

        $this->upload($this->ana, $this->xml([$this->item('Best Paper SBES')]))
            ->assertJsonPath('awards_summary', $this->summary(created: 1));

        $mine = $this->myAwards($this->ana);
        $this->assertCount(1, $mine);
        $this->assertSame('to_review', $mine[0]['status']);
        $this->assertNotContains($mine[0]['id'], [$first, $second]);

        $after = collect($this->actingAs($admin)->getJson('/api/admin/awards')->json('data'))
            ->whereIn('id', [$first, $second])->values()->all();
        $this->assertEquals(
            collect($before)->map(fn ($a) => [$a['id'], $a['winners'], $a['status']])->all(),
            collect($after)->map(fn ($a) => [$a['id'], $a['winners'], $a['status']])->all(),
        );
    }

    public function test_ca57_ca58_item_matching_award_to_review_from_another_curriculum(): void
    {
        $this->upload($this->carla, $this->xml([$this->item('Prêmio CTD 2024')], '2222', 'Carla Mendes'))
            ->assertJsonPath('awards_summary.created_to_review', 1);

        $this->upload($this->ana, $this->xml([$this->item('premio ctd 2024')]))
            ->assertJsonPath('awards_summary', $this->summary(added: 1));

        $carlaAward = $this->myAwards($this->carla)[0];
        $anaAward = $this->myAwards($this->ana)[0];
        $this->assertSame($carlaAward['id'], $anaAward['id']);
        $this->assertSame('to_review', $anaAward['status']);
        $this->assertSame($this->carla->id, $anaAward['submitted_by']['id']);
        $this->assertEqualsCanonicalizing([$this->carla->id, $this->ana->id], array_column($anaAward['winners'], 'user_id'));
    }

    public function test_ca61_items_without_name_or_with_invalid_year_are_ignored(): void
    {
        $nextYear = (int) date('Y') + 1;

        $this->upload($this->ana, $this->xml([
            $this->item('', 2024, 'SBC', ''),
            $this->item('Prêmio sem ano', ''),
            $this->item('Prêmio antigo demais', 1899),
            $this->item('Prêmio do futuro', $nextYear),
            $this->item('Prêmio válido', 2020, ''),
        ]))->assertJsonPath('awards_summary', $this->summary(created: 1, ignored: 4));

        $awards = $this->myAwards($this->ana);
        $this->assertCount(1, $awards);
        $this->assertSame('Prêmio válido', $awards[0]['title']);
        $this->assertSame('Prêmio registrado no Currículo Lattes.', $awards[0]['description']);
    }

    public function test_ca62_resending_same_xml_creates_changes_and_deletes_nothing(): void
    {
        $id = $this->manualAward([$this->link($this->carla)]);
        $xml = $this->xml([$this->item('Best Paper SBES'), $this->item('Prêmio CTD', 2022)]);

        $this->upload($this->ana, $xml)->assertJsonPath('awards_summary', $this->summary(created: 1, added: 1));
        $before = $this->myAwards($this->ana);

        $this->upload($this->ana, $xml)->assertJsonPath('awards_summary', $this->summary(existing: 2));
        $this->assertEquals($before, $this->myAwards($this->ana));

        // Prêmio removido do Lattes continua no portal.
        $this->upload($this->ana, $this->xml([$this->item('Prêmio CTD', 2022)]))
            ->assertJsonPath('awards_summary', $this->summary(existing: 1));
        $this->assertEquals($before, $this->myAwards($this->ana));
        $this->assertContains($id, array_column($this->myAwards($this->ana), 'id'));
    }

    public function test_ca63_item_whose_owner_left_the_award_does_not_come_back(): void
    {
        $id = $this->manualAward([$this->link($this->carla)]);
        $xml = $this->xml([$this->item('Best Paper SBES')]);

        $this->upload($this->ana, $xml)->assertJsonPath('awards_summary', $this->summary(added: 1));
        $this->actingAs($this->ana)->postJson("/api/portal/awards/{$id}/leave")->assertNoContent();
        $this->assertSame([], $this->myAwards($this->ana));

        $this->upload($this->ana, $xml)->assertJsonPath('awards_summary', $this->summary(existing: 1));
        $this->assertSame([], $this->myAwards($this->ana));
    }

    public function test_ca63_item_whose_award_was_deleted_does_not_come_back(): void
    {
        $xml = $this->xml([$this->item('Título de doutor')]);
        $this->upload($this->ana, $xml)->assertJsonPath('awards_summary.created_to_review', 1);
        $id = $this->myAwards($this->ana)[0]['id'];

        $this->actingAs($this->ana)->deleteJson("/api/portal/awards/{$id}")->assertNoContent();

        $this->upload($this->ana, $xml)->assertJsonPath('awards_summary', $this->summary(existing: 1));
        $this->assertSame([], $this->myAwards($this->ana));
    }

    public function test_ca64_resending_lattes_deletes_no_award_of_any_source(): void
    {
        $manual = $this->manualAward([$this->link($this->carla), $this->link($this->ana)], ['title' => 'Prêmio manual']);
        Award::factory()->create(['user_id' => $this->ana->id, 'title' => 'Prêmio da planilha', 'source' => 'spreadsheet']);

        $this->upload($this->ana, $this->xml([$this->item('Outro prêmio')]))->assertCreated();
        $this->upload($this->ana, $this->xml([]))->assertCreated();

        $titles = array_column($this->myAwards($this->ana), 'title');
        $this->assertEqualsCanonicalizing(['Prêmio manual', 'Prêmio da planilha', 'Outro prêmio'], $titles);
        $this->assertContains($manual, array_column($this->myAwards($this->ana), 'id'));
    }

    public function test_ca65_student_with_upload_disabled_gets_403_and_no_award_is_imported(): void
    {
        app(SystemFunctionService::class)->setLattesXmlUploadEnabled(false);

        $this->upload($this->ana, $this->xml([$this->item('Prêmio CTD')]))
            ->assertForbidden();

        $this->assertSame([], $this->myAwards($this->ana));
    }

    public function test_ca66_invalid_file_fails_and_no_award_is_imported(): void
    {
        foreach (['isto não é um xml', '<?xml version="1.0" encoding="UTF-8"?><CURRICULO-VITAE><DADOS'] as $contents) {
            $response = $this->actingAs($this->ana)->post('/api/portal/lattes-update', [
                'file' => UploadedFile::fake()->createWithContent('curriculo.xml', $contents),
            ], ['Accept' => 'application/json'])->assertUnprocessable();

            $this->assertSame(['file'], array_column($response->json('errors'), 'field'));
        }

        $zip = tempnam(sys_get_temp_dir(), 'zip');
        $archive = new \ZipArchive();
        $archive->open($zip, \ZipArchive::OVERWRITE);
        $archive->addFromString('a.xml', $this->xml([$this->item('Prêmio CTD')]));
        $archive->addFromString('b.xml', $this->xml([$this->item('Prêmio CTD')]));
        $archive->close();

        $this->actingAs($this->ana)->post('/api/portal/lattes-update', [
            'file' => new UploadedFile($zip, 'curriculo.zip', 'application/zip', null, true),
        ], ['Accept' => 'application/json'])->assertUnprocessable();

        $this->assertSame([], $this->myAwards($this->ana));
    }

    public function test_ca67_repeated_items_in_same_xml_create_at_most_one_award(): void
    {
        $this->upload($this->ana, $this->xml([
            $this->item('Prêmio CTD', 2022),
            $this->item('  PRÊMIO   ctd ', 2022),
        ]))->assertJsonPath('awards_summary', $this->summary(created: 1, existing: 1));

        $awards = $this->myAwards($this->ana);
        $this->assertCount(1, $awards);
        $this->assertCount(1, $awards[0]['winners']);
    }

    /** Cadastro manual, como o formulário envia, sem confirmar prêmio parecido. */
    private function register(User $as, array $overrides = []): TestResponse
    {
        return $this->actingAs($as)->postJson('/api/portal/awards', array_merge([
            'title' => 'Best Paper',
            'grantor_id' => AwardGrantor::where('name', 'SBC')->value('id'),
            'winners' => [$this->link($as)],
            'year' => 2024,
            'scope' => 'national',
            'award_category_id' => AwardCategory::where('name', 'Best paper')->value('id'),
            'description' => 'Melhor artigo do Simpósio Brasileiro de Engenharia de Software.',
        ], $overrides));
    }

    public function test_ca106_manual_registration_of_award_imported_from_own_lattes_is_refused(): void
    {
        $this->upload($this->ana, $this->xml([$this->item('Best Paper')]))->assertCreated();
        $importedId = $this->myAwards($this->ana)[0]['id'];

        $attempts = [
            [],
            ['title' => '  bést   PAPER '],
            ['winners' => [$this->link($this->ana), $this->link($this->carla)]],
            ['confirm_similar' => true],
        ];
        foreach ($attempts as $attempt) {
            $this->register($this->ana, $attempt)
                ->assertStatus(409)
                ->assertJsonPath('duplicate_of', $importedId)
                ->assertJsonPath('to_review', true);
        }

        $this->assertCount(1, $this->myAwards($this->ana));
    }

    public function test_ca107_manual_registration_with_another_grantor_asks_for_confirmation(): void
    {
        $this->upload($this->ana, $this->xml([$this->item('Best Paper')]))->assertCreated();
        $importedId = $this->myAwards($this->ana)[0]['id'];

        $this->register($this->ana, ['grantor_id' => null])
            ->assertStatus(409)
            ->assertJsonMissingPath('duplicate_of')
            ->assertJsonPath('similar.0.id', $importedId)
            ->assertJsonPath('similar.0.to_review', true);
        $this->assertCount(1, $this->myAwards($this->ana));

        $this->register($this->ana, ['grantor_id' => null, 'confirm_similar' => true])->assertCreated();
        $this->assertCount(2, $this->myAwards($this->ana));
    }

    public function test_ca107_event_inside_the_lattes_name_is_recognized(): void
    {
        $this->upload($this->ana, $this->xml([$this->item('Best Paper – SBES 2024')]))->assertCreated();
        $importedId = $this->myAwards($this->ana)[0]['id'];

        $this->register($this->ana, ['grantor_id' => AwardGrantor::firstOrCreate(['name' => 'SBES'])->id])
            ->assertStatus(409)
            ->assertJsonPath('similar.0.id', $importedId);
    }

    public function test_ca107_similar_list_has_both_the_award_to_review_and_the_confirmed_one(): void
    {
        $confirmedId = $this->register($this->ana, ['title' => 'Outro prêmio', 'grantor_id' => null])->assertCreated()->json('data.id');
        $this->upload($this->ana, $this->xml([$this->item('Best Paper')]))->assertCreated();
        $importedId = collect($this->myAwards($this->ana))->firstWhere('status', 'to_review')['id'];

        $similar = $this->register($this->ana, ['grantor_id' => null])->assertStatus(409)->json('similar');

        $this->assertEqualsCanonicalizing([$confirmedId, $importedId], array_column($similar, 'id'));
    }

    public function test_ca108_coauthor_outside_the_award_to_review_can_confirm_instead_of_being_blocked(): void
    {
        $this->upload($this->ana, $this->xml([$this->item('Best Paper')]))->assertCreated();
        $winners = ['winners' => [$this->link($this->carla), $this->link($this->ana)]];

        $this->register($this->carla, $winners)
            ->assertStatus(409)
            ->assertJsonMissingPath('duplicate_of')
            ->assertJsonPath('similar.0.to_review', true);

        $this->register($this->carla, [...$winners, 'confirm_similar' => true])->assertCreated();
    }

    public function test_ca109_other_awards_are_registered_manually_after_the_import(): void
    {
        $this->upload($this->ana, $this->xml([$this->item('Best Paper')]))->assertCreated();

        $this->register($this->ana, ['title' => 'Prêmio de Teses'])->assertCreated();
        $this->register($this->ana, ['year' => 2023])->assertCreated();
        // Mesmo nome e ano, sem ninguém em comum.
        $this->register($this->carla)->assertCreated();
    }

    public function test_ca109_discarded_award_can_be_registered_manually(): void
    {
        $this->upload($this->ana, $this->xml([$this->item('Best Paper')]))->assertCreated();
        $importedId = $this->myAwards($this->ana)[0]['id'];
        $this->actingAs($this->ana)->postJson("/api/portal/awards/{$importedId}/discard")->assertNoContent();

        $this->register($this->ana)->assertCreated();
    }

    public function test_ca109_award_registered_manually_is_not_duplicated_by_a_later_upload(): void
    {
        $this->register($this->ana)->assertCreated();

        $this->upload($this->ana, $this->xml([$this->item('Best Paper')]))
            ->assertCreated()
            ->assertJsonPath('awards_summary', $this->summary(existing: 1));

        $this->assertCount(1, $this->myAwards($this->ana));
    }
}
