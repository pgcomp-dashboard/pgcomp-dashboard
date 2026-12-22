<?php

namespace Tests\Unit;

use App\Domain\Qualis\ConferenceNameNormalizer;
use App\Models\Publishers;
use App\Services\PublisherService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PublisherServiceTest extends TestCase
{
    public function test_prefers_approved_publisher_by_acronym_or_name()
    {
        $service = app(PublisherService::class);

        $approved = Publishers::create([
            'initials' => 'SBRC',
            'name' => 'Simpósio Brasileiro de Redes de Computadores',
            'publisher_type' => 'conference',
            'is_approved' => true,
        ]);

        $result = $service->findPublisherByConferenceName('SBRC - Simpósio Brasileiro de Redes de Computadores 2023', true);

        $this->assertNotNull($result);
        $this->assertEquals($approved->id, $result->id);
    }

    public function test_falls_back_to_pending_when_only_approved_false()
    {
        $service = app(PublisherService::class);

        $pending = Publishers::create([
            'initials' => null,
            'name' => 'Toy Conference',
            'publisher_type' => 'conference',
            'is_approved' => false,
        ]);

        $result = $service->findPublisherByConferenceName('Toy Conference', false);

        $this->assertNotNull($result);
        $this->assertEquals($pending->id, $result->id);
    }

    public function test_excluded_term_suppresses_acronym_matching()
    {
        $service = app(PublisherService::class);

        Publishers::create([
            'initials' => 'SBRC',
            'name' => 'Simpósio Brasileiro de Redes de Computadores',
            'publisher_type' => 'conference',
            'is_approved' => true,
        ]);

        $result = $service->findPublisherByConferenceName('WORKSHOP DE COMPUTAÇÃO - SBRC', true);

        $this->assertNull($result);
    }

    public function test_acronym_as_conference_name_matches_initials()
    {
        $service = app(PublisherService::class);

        $approved = Publishers::create([
            'initials' => 'SBISI',
            'name' => 'Brazilian Symposium on Information Systems',
            'publisher_type' => 'conference',
            'is_approved' => true,
        ]);

        $result = $service->findPublisherByConferenceName('SBISI', true);

        $this->assertNotNull($result);
        $this->assertEquals($approved->id, $result->id);
    }

    public function test_ordinal_prefix_in_name_is_removed_before_search()
    {
        $service = app(PublisherService::class);

        $approved = Publishers::create([
            'initials' => null,
            'name' => 'Simpósio Brasileiro de Redes de Computadores',
            'publisher_type' => 'conference',
            'is_approved' => true,
        ]);

        $result = $service->findPublisherByConferenceName('XXXVI Simpósio Brasileiro de Redes de Computadores', true);

        $this->assertNotNull($result);
        $this->assertEquals($approved->id, $result->id);
    }

    public function test_name_with_punctuation_matches_after_normalization()
    {
        $service = app(PublisherService::class);

        $approved = Publishers::create([
            'initials' => null,
            'name' => 'american scientific research journal for engineering, technology, and sciences',
            'publisher_type' => 'conference',
            'is_approved' => true,
        ]);

        $result = $service->findPublisherByConferenceName('american scientific research journal for engineering , technology , and sciences', true);

        $this->assertNotNull($result);
        $this->assertEquals($approved->id, $result->id);
    }

    public function test_numeric_ordinal_prefix_is_removed()
    {
        $service = app(PublisherService::class);

        $approved = Publishers::create([
            'initials' => null,
            'name' => 'Conference of Widgets',
            'publisher_type' => 'conference',
            'is_approved' => true,
        ]);

        $result = $service->findPublisherByConferenceName('36º Conference of Widgets', true);

        $this->assertNotNull($result);
        $this->assertEquals($approved->id, $result->id);
    }

    public function test_returns_null_when_conference_name_is_empty_string()
    {
        $service = app(PublisherService::class);

        Publishers::create([
            'initials' => null,
            'name' => 'Conference of Widgets',
            'publisher_type' => 'conference',
            'is_approved' => true,
        ]);

        $resultEmpty = $service->findPublisherByConferenceName('', true);
        $resultSpaces = $service->findPublisherByConferenceName('   ', true);

        $this->assertNull($resultEmpty);
        $this->assertNull($resultSpaces);
    }

    /** Casos reais do Lattes em produção (issue #356). */
    public static function editionNames(): array
    {
        return [
            'ordinal' => ['25th International Conference on Autonomous Agents and Multiagent Systems', 'international conference on autonomous agents and multiagent systems'],
            'ano e sigla' => ['2013 IEEE Intelligent Vehicles Symposium (IV)', 'intelligent vehicles symposium'],
            'the + ordinal' => ['the 18th International Software Product Line Conference', 'international software product line conference'],
            'por extenso' => ['Twelfth International Conference on Software Engineering', 'international conference on software engineering'],
            'romano' => ['XXI SIMPÓSIO BRASILEIRO DE SISTEMAS DE INFORMAÇÃO (SBSI 2025)', 'simposio brasileiro de sistemas de informacao'],
            'romano com traço' => ['VIII - Encontro Anual de Tecnologia da Informação', 'encontro anual de tecnologia da informacao'],
            'ordinal pt' => ['9º Simpósio Brasileiro de Gestão', 'simposio brasileiro de gestao'],
            'nome dos anais' => ['Proceedings of the Brazilian Symposium on Multimedia and the Web', 'brazilian symposium on multimedia and the web'],
            'anais + romano' => ['Anais do XXI Simpósio Brasileiro de Sistemas de Informação', 'simposio brasileiro de sistemas de informacao'],
            'número do tema fica' => ['International Conference on 3D Vision', 'international conference on 3d vision'],
            'workshop fica' => ['33rd Annual IEEE Software Engineering Workshop', 'software engineering workshop'],
            'palavra com letra romana fica' => ['Visual Computing Conference', 'visual computing conference'],
        ];
    }

    #[DataProvider('editionNames')]
    public function test_normalizer_removes_only_edition_and_year(string $name, string $expected)
    {
        $this->assertSame($expected, ConferenceNameNormalizer::normalize($name));
    }

    public function test_conference_with_edition_number_matches_approved_conference()
    {
        $approved = $this->conference('International Conference on Autonomous Agents and Multiagent Systems', true);

        $result = app(PublisherService::class)
            ->findPublisherByConferenceName('25th International Conference on Autonomous Agents and Multiagent Systems', true);

        $this->assertSame($approved->id, $result?->id);
    }

    public function test_two_candidates_after_normalization_are_not_linked()
    {
        $this->conference('IEEE Conference on Widgets', true);
        $this->conference('ACM Conference on Widgets', true);

        $this->assertNull(app(PublisherService::class)->findApprovedConferenceByNormalizedName('10th Conference on Widgets'));
    }

    private function conference(string $name, bool $approved): Publishers
    {
        return Publishers::create(['name' => $name, 'publisher_type' => 'conference', 'is_approved' => $approved]);
    }
}
