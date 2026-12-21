<?php

namespace Tests\Feature;

use App\Enums\ProductionSource;
use App\Models\Production;
use App\Models\Publishers;
use App\Models\User;
use App\Services\ProductionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LattesImportFixTest extends TestCase
{
    use DatabaseTransactions;

    public function test_lattes_import_does_not_overwrite_productions_without_doi()
    {
        $user = User::factory()->create();

        $data = [
            'lattes_xml_uploaded_at' => now(),
            'productions' => [
                [
                    'title' => 'Production One',
                    'year' => '2023',
                    'nature' => 'COMPLETO',
                    'doi' => null,
                    'source' => 'xml',
                ],
                [
                    'title' => 'Production Two',
                    'year' => '2023',
                    'nature' => 'COMPLETO',
                    'doi' => null,
                    'source' => 'xml',
                ],
            ],
        ];

        $user->updateLattes($data);

        // Should have 2 distinct productions
        $count = Production::whereIn('title', ['Production One', 'Production Two'])->count();
        $this->assertEquals(2, $count);
        $this->assertDatabaseHas('productions', ['title' => 'Production One', 'doi' => null]);
        $this->assertDatabaseHas('productions', ['title' => 'Production Two', 'doi' => null]);
    }

    public function test_lattes_import_overwrites_same_production_by_doi()
    {
        $user = User::factory()->create();
        $doi = 'http://dx.doi.org/10.1234/test';

        $data = [
            'lattes_xml_uploaded_at' => now(),
            'productions' => [
                [
                    'title' => 'Initial Title',
                    'year' => '2023',
                    'nature' => 'COMPLETO',
                    'doi' => $doi,
                    'source' => 'xml',
                ],
            ],
        ];

        $user->updateLattes($data);

        $updateData = [
            'lattes_xml_uploaded_at' => now(),
            'productions' => [
                [
                    'title' => 'Updated Title',
                    'year' => '2023',
                    'nature' => 'COMPLETO',
                    'doi' => $doi,
                    'source' => 'xml',
                ],
            ],
        ];

        $user->updateLattes($updateData);

        // Should still have 1 production for this DOI, but with updated title
        $this->assertDatabaseHas('productions', ['title' => 'Updated Title', 'doi' => $doi]);
        $this->assertDatabaseMissing('productions', ['title' => 'Initial Title', 'doi' => $doi]);
    }

    public function test_lattes_import_overwrites_same_production_by_title_and_year_if_no_doi()
    {
        $user = User::factory()->create();

        $data = [
            'lattes_xml_uploaded_at' => now(),
            'productions' => [
                [
                    'title' => 'Same Production',
                    'year' => '2023',
                    'nature' => 'COMPLETO',
                    'doi' => null,
                    'source' => 'xml',
                ],
            ],
        ];

        $user->updateLattes($data);

        $updateData = [
            'lattes_xml_uploaded_at' => now(),
            'productions' => [
                [
                    'title' => 'Same Production',
                    'year' => '2023',
                    'nature' => 'COMPLETO',
                    'doi' => null,
                    'source' => 'xml',
                    'home_page' => 'http://example.com',
                ],
            ],
        ];

        $user->updateLattes($updateData);

        // Should still have 1 production for this title/year
        $count = Production::where('title', 'Same Production')->where('year', 2023)->count();
        $this->assertEquals(1, $count);
        $this->assertDatabaseHas('productions', ['title' => 'Same Production', 'home_page' => 'http://example.com']);
    }

    public function test_lattes_import_handles_empty_doi_prefix_safety_case()
    {
        $user = User::factory()->create();

        $data = [
            'lattes_xml_uploaded_at' => now(),
            'productions' => [
                [
                    'title' => 'Production One',
                    'year' => '2023',
                    'nature' => 'COMPLETO',
                    'doi' => 'http://dx.doi.org/',
                    'source' => 'xml',
                ],
                [
                    'title' => 'Production Two',
                    'year' => '2023',
                    'nature' => 'COMPLETO',
                    'doi' => 'http://dx.doi.org/',
                    'source' => 'xml',
                ],
            ],
        ];

        $user->updateLattes($data);

        // Should have 2 distinct productions because 'http://dx.doi.org/' is treated as null
        $count = Production::whereIn('title', ['Production One', 'Production Two'])->count();
        $this->assertEquals(2, $count);
    }

    /** Reenvio não desfaz ajuste manual (decisão de 15/12/2026): só os campos editados ficam. */
    public function test_reimport_keeps_manually_edited_fields_and_updates_the_others()
    {
        $user = User::factory()->create();
        $lattesPublisher = Publishers::factory()->create(['publisher_type' => 'conference']);
        $chosenPublisher = Publishers::factory()->create(['publisher_type' => 'conference']);
        $item = ['title' => 'Titulo do Lattes', 'year' => '2023', 'nature' => 'COMPLETO', 'doi' => null,
            'source' => 'xml', 'publisher_type' => 'conference', 'publisher_id' => $lattesPublisher->id];

        $user->updateLattes(['productions' => [$item]]);
        $production = Production::where('title', 'Titulo do Lattes')->firstOrFail();
        app(ProductionService::class)->update($production, ['title' => 'Titulo corrigido', 'publisher_id' => $chosenPublisher->id]);

        $user->updateLattes(['productions' => [$item + ['home_page' => 'http://example.com']]]);

        $this->assertSame(1, Production::where('year', 2023)->whereIn('title', ['Titulo do Lattes', 'Titulo corrigido'])->count());
        $production->refresh();
        $this->assertSame('Titulo corrigido', $production->title);
        $this->assertSame($chosenPublisher->id, $production->publisher_id);
        $this->assertSame('http://example.com', $production->home_page);
        $this->assertSame(ProductionSource::MANUAL, $production->source);
    }

    /** Cadastro à mão ou por DOI que também está no Lattes: só vincula, sem sobrescrever nem duplicar. */
    public function test_import_links_hand_registered_productions_without_overwriting_them()
    {
        $user = User::factory()->create();
        $doi = 'http://dx.doi.org/10.1234/cadastrada';
        $manual = Production::factory()->create(['source' => ProductionSource::MANUAL, 'title' => 'Cadastrada a mao', 'year' => 2023, 'doi' => null]);
        $byDoi = Production::factory()->create(['source' => ProductionSource::DOI, 'title' => 'Cadastrada por DOI', 'doi' => $doi]);
        $item = ['year' => '2023', 'nature' => 'COMPLETO', 'source' => 'xml', 'home_page' => 'http://example.com'];

        $ids = $user->updateLattes(['productions' => [
            $item + ['title' => 'Cadastrada a mao', 'doi' => 'http://dx.doi.org/10.1234/nova'],
            $item + ['title' => 'Outro titulo', 'doi' => $doi],
        ]]);

        $this->assertSame([$manual->id, $byDoi->id], $ids);
        $this->assertNull($manual->refresh()->doi);
        $this->assertSame('Cadastrada por DOI', $byDoi->refresh()->title);
        $this->assertSame(ProductionSource::DOI, $byDoi->source);
    }

    public function test_reimport_removes_imported_productions_missing_from_lattes_but_keeps_manual_ones()
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $imported = Production::factory()->create(['source' => ProductionSource::XML]);
        $manual = Production::factory()->create(['source' => ProductionSource::MANUAL]);
        $user->writerOf()->attach([$imported->id, $manual->id]);
        Storage::disk('local')->put('lattes.xml', '<?xml version="1.0" encoding="UTF-8"?>
            <CURRICULO-VITAE DATA-ATUALIZACAO="01012024" HORA-ATUALIZACAO="000000" NUMERO-IDENTIFICADOR="1234567890123456">
                <DADOS-GERAIS NOME-COMPLETO="Test User"/>
            </CURRICULO-VITAE>');

        app(ProductionService::class)->importFromLattes($user, 'lattes.xml');

        $this->assertModelMissing($imported);
        $this->assertTrue($user->writerOf()->whereKey($manual->id)->exists());
    }
}
