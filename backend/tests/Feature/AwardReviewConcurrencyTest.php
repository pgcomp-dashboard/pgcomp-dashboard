<?php

namespace Tests\Feature;

use App\Enums\UserRelationType;
use App\Models\AwardCategory;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\BuildsLattesAwardsXml;
use Tests\Feature\Concerns\RunsParallelRequests;
use Tests\TestCase;

/** Revisão e importação de prêmios do Lattes com requisições simultâneas. */
class AwardReviewConcurrencyTest extends TestCase
{
    use BuildsLattesAwardsXml;
    use RunsParallelRequests;

    private User $ana;

    private User $carla;

    private int $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRunsParallelRequests();
        Storage::fake();
        $this->ana = User::factory()->create(['name' => 'Ana Souza', 'type' => 'student', 'is_approved' => true]);
        $this->carla = User::factory()->create(['name' => 'Carla Mendes', 'type' => 'professor', 'is_approved' => true]);
        $this->category = AwardCategory::firstOrCreate(['name' => 'Best paper'])->id;
    }

    private function upload(User $as, string $title)
    {
        return $this->actingAs($as)->post('/api/portal/lattes-update', [
            'file' => UploadedFile::fake()->createWithContent('curriculo.xml', $this->lattesXml(
                [$this->lattesItem($title)],
                str_pad((string) $as->id, 16, '0', STR_PAD_LEFT),
                $as->name,
            )),
        ], ['Accept' => 'application/json']);
    }

    private function myAwards(User $user): array
    {
        return $this->actingAs($user)->getJson('/api/portal/awards')->assertOk()->json('data');
    }

    private function payload(User $winner, string $title): array
    {
        return [
            'title' => $title,
            'winners' => [['user_id' => $winner->id, 'name' => $winner->name, 'recipient_type' => $winner->type->value]],
            'year' => 2024,
            'scope' => 'national',
            'award_category_id' => $this->category,
            'description' => 'Descrição do prêmio.',
            'confirm_similar' => true,
        ];
    }

    public function test_ca78_ca81_discard_that_races_with_a_confirmation_keeps_the_confirmed_award(): void
    {
        $this->upload($this->ana, 'Prêmio CTD')->assertCreated();
        $id = $this->myAwards($this->ana)[0]['id'];

        // O descarte lê o prêmio ainda a revisar; a confirmação é gravada antes de ele agir.
        $statuses = $this->inParallel([
            'discard' => [
                'send' => fn () => $this->actingAs($this->ana)->postJson("/api/portal/awards/{$id}/discard"),
                'pauseAfter' => '/^select \* from `awards` where `id` = \?/',
                'pause' => 1.5,
            ],
            'confirm' => [
                'send' => fn () => $this->actingAs($this->ana)->postJson("/api/portal/awards/{$id}", $this->payload($this->ana, 'Prêmio CTD')),
                'pauseAfter' => '/^$/',
                'pause' => 0,
                'delay' => 0.3,
            ],
        ]);

        $this->assertSame(200, $statuses['confirm']);
        $this->assertSame(422, $statuses['discard']);
        $awards = $this->myAwards($this->ana);
        $this->assertSame([$id], array_column($awards, 'id'));
        $this->assertSame('confirmed', $awards[0]['status']);
    }

    public function test_ca78_ca84_include_that_races_with_a_confirmation_keeps_the_confirmed_award(): void
    {
        $this->ana->advisors()->attach($this->carla->id, ['relation_type' => UserRelationType::ADVISOR]);
        $candidate = $this->actingAs($this->carla)
            ->postJson('/api/portal/awards', $this->payload($this->carla, 'Best Paper SBES'))
            ->assertCreated()->json('data.id');
        $this->upload($this->ana, 'Melhor artigo SBES')->assertCreated();
        $id = $this->myAwards($this->ana)[0]['id'];

        // "É este" lê o prêmio ainda a revisar; a confirmação é gravada antes de ele agir.
        $statuses = $this->inParallel([
            'include' => [
                'send' => fn () => $this->actingAs($this->ana)->postJson("/api/portal/awards/{$id}/candidates/{$candidate}/include"),
                'pauseAfter' => '/^select \* from `awards` where `id` = \?/',
                'pause' => 1.5,
            ],
            'confirm' => [
                'send' => fn () => $this->actingAs($this->ana)->postJson("/api/portal/awards/{$id}", $this->payload($this->ana, 'Melhor artigo SBES')),
                'pauseAfter' => '/^$/',
                'pause' => 0,
                'delay' => 0.3,
            ],
        ]);

        $this->assertSame(200, $statuses['confirm']);
        $this->assertSame(422, $statuses['include']);
        $this->assertSame([$id], array_column($this->myAwards($this->ana), 'id'));
    }
}
