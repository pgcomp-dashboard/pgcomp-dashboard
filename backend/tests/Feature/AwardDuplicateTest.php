<?php

namespace Tests\Feature;

use App\Models\Award;
use App\Models\AwardCategory;
use App\Models\User;
use App\Services\AwardDuplicateChecker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Duplicata e duplicata parcial (docs/spec-premios.md, RF-02).
 */
class AwardDuplicateTest extends TestCase
{
    use RefreshDatabase;

    private User $ana;
    private User $carla;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ana = User::factory()->create(['name' => 'Ana Souza', 'type' => 'student']);
        $this->carla = User::factory()->create(['name' => 'Carla Mendes', 'type' => 'professor', 'is_approved' => true]);
    }

    private function linked(User $user): array
    {
        return ['user_id' => $user->id, 'name' => $user->name, 'recipient_type' => $user->type->value];
    }

    private function category(string $name = 'Best paper'): int
    {
        return AwardCategory::where('name', $name)->value('id');
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Best Paper – SBES 2024',
            'winners' => [$this->linked($this->ana), $this->linked($this->carla)],
            'year' => 2024,
            'scope' => 'national',
            'award_category_id' => $this->category(),
            'description' => 'Melhor artigo do Simpósio Brasileiro de Engenharia de Software.',
        ], $overrides);
    }

    private function register(User $as, array $overrides = [])
    {
        return $this->actingAs($as)->postJson('/api/portal/awards', $this->payload($overrides));
    }

    public function test_ca08_coauthor_registering_the_same_award_is_refused(): void
    {
        $existingId = $this->register($this->ana)->assertCreated()->json('data.id');

        $this->register($this->carla, [
            'winners' => [$this->linked($this->carla), $this->linked($this->ana)],
        ])
            ->assertStatus(409)
            ->assertJsonPath('errors.0.description', 'Este prêmio já está registrado.')
            ->assertJsonPath('duplicate_of', $existingId);

        $this->assertDatabaseCount('awards', 1);
    }

    public function test_ca08_confirmation_does_not_bypass_an_exact_duplicate(): void
    {
        $this->register($this->ana)->assertCreated();

        $this->register($this->carla, ['confirm_similar' => true])->assertStatus(409);

        $this->assertDatabaseCount('awards', 1);
    }

    public function test_ca09_spelling_and_order_do_not_fool_the_check(): void
    {
        $this->register($this->ana, [
            'winners' => [$this->linked($this->ana), ['name' => 'José Pereira', 'recipient_type' => 'staff']],
        ])->assertCreated();

        $this->register($this->ana, [
            'title' => '  best paper –   sbes 2024 ',
            'winners' => [['name' => 'jose  PEREIRA', 'recipient_type' => 'staff'], $this->linked($this->ana)],
        ])->assertStatus(409)->assertJsonPath('errors.0.description', 'Este prêmio já está registrado.');

        $this->assertDatabaseCount('awards', 1);
    }

    public function test_ca10_ca11_partial_duplicate_requires_confirmation(): void
    {
        $existingId = $this->register($this->ana)->assertCreated()->json('data.id');
        $colleague = User::factory()->create(['type' => 'student']);

        // Ana e um colega, mesma categoria e ano: Ana em comum com o prêmio existente.
        $partial = ['winners' => [$this->linked($this->ana), $this->linked($colleague)]];

        $this->register($this->ana, $partial)
            ->assertStatus(409)
            ->assertJsonPath('similar.0.id', $existingId)
            ->assertJsonPath('similar.0.title', 'Best Paper – SBES 2024')
            ->assertJsonPath('similar.0.year', 2024)
            ->assertJsonPath('similar.0.category_name', 'Best paper')
            ->assertJsonCount(2, 'similar.0.winners');
        $this->assertDatabaseCount('awards', 1);

        $this->register($this->ana, [...$partial, 'confirm_similar' => true])->assertCreated();
        $this->assertDatabaseCount('awards', 2);
    }

    public function test_ca11_edit_into_partial_duplicate_needs_confirmation_and_then_returns_200(): void
    {
        $this->register($this->ana)->assertCreated();
        $otherId = $this->register($this->ana, [
            'title' => 'Outro prêmio',
            'winners' => [$this->linked($this->ana)],
            'award_category_id' => $this->category('Menção Honrosa'),
        ])->assertCreated()->json('data.id');

        $edit = $this->payload([
            'title' => 'Outro prêmio',
            'winners' => [$this->linked($this->ana)],
        ]);

        $this->actingAs($this->ana)->postJson("/api/portal/awards/{$otherId}", $edit)->assertStatus(409);
        $this->actingAs($this->ana)
            ->postJson("/api/portal/awards/{$otherId}", [...$edit, 'confirm_similar' => true])
            ->assertOk();
    }

    public function test_ca12_legacy_award_without_title_is_only_a_partial_duplicate(): void
    {
        $legacy = Award::factory()->create(['year' => 2024, 'award_category_id' => $this->category()]);
        $legacy->winners()->create(['user_id' => $this->ana->id, 'name' => 'Ana Souza', 'recipient_type' => 'student']);
        $legacy->winners()->create(['user_id' => $this->carla->id, 'name' => 'Carla Mendes', 'recipient_type' => 'professor']);

        $this->register($this->ana)
            ->assertStatus(409)
            ->assertJsonMissingPath('duplicate_of')
            ->assertJsonPath('similar.0.id', $legacy->id);

        $this->register($this->ana, ['confirm_similar' => true])->assertCreated();
    }

    public function test_ca13_simultaneous_registrations_create_exactly_one_award(): void
    {
        $existingId = $this->register($this->ana)->assertCreated()->json('data.id');

        // Simula a corrida: a verificação prévia não enxerga o cadastro concorrente.
        $this->app->instance(AwardDuplicateChecker::class, new class extends AwardDuplicateChecker {
            public function assertAccepted(int $categoryId, int $year, ?string $key, array $identities, ?int $exceptAwardId, bool $confirmSimilar): void
            {
            }
        });
        // O roteador guarda o controller (e o service) da primeira requisição.
        foreach ($this->app['router']->getRoutes() as $route) {
            $route->flushController();
        }

        $this->register($this->carla)
            ->assertStatus(409)
            ->assertJsonPath('errors.0.description', 'Este prêmio já está registrado.')
            ->assertJsonPath('duplicate_of', $existingId);

        $this->assertDatabaseCount('awards', 1);
        $this->assertDatabaseCount('award_winners', 2);
    }

    public function test_ca14_same_people_category_and_year_with_another_title_is_partial(): void
    {
        $this->register($this->ana)->assertCreated();

        $this->register($this->ana, ['title' => 'Best Paper – SBRC 2024'])
            ->assertStatus(409)
            ->assertJsonMissingPath('duplicate_of')
            ->assertJsonCount(1, 'similar');

        $this->register($this->ana, ['title' => 'Best Paper – SBRC 2024', 'confirm_similar' => true])->assertCreated();
    }

    public function test_ca15_no_winner_in_common_is_accepted_without_confirmation(): void
    {
        $this->register($this->ana)->assertCreated();
        $otherStudent = User::factory()->create(['type' => 'student']);

        $this->register($otherStudent, ['winners' => [$this->linked($otherStudent)]])->assertCreated();
    }
}
