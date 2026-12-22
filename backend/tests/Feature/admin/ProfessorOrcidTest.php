<?php

namespace Tests\Feature\Admin;

use App\Enums\UserType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** ORCID na janela de docentes: campo vazio grava nulo, inclusive no lugar dos zeros antigos. */
class ProfessorOrcidTest extends TestCase
{
    use RefreshDatabase;

    public function test_empty_orcid_is_saved_as_null(): void
    {
        $admin = User::factory()->admin()->create(['is_approved' => true]);

        foreach (['0000-0000-0000-0000', '0000-0002-1825-0097', null] as $saved) {
            $professor = User::factory()->create(['type' => UserType::PROFESSOR, 'is_approved' => true, 'orcid' => $saved]);

            $this->actingAs($admin)
                ->putJson("/api/admin/professors/{$professor->id}", ['orcid' => ''])
                ->assertOk()
                ->assertJsonPath('data.orcid', null);

            $this->assertNull($professor->refresh()->orcid);
        }
    }
}
