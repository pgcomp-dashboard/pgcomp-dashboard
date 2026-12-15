<?php

namespace Tests\Unit\Services;

use App\Enums\UserType;
use App\Models\Project;
use App\Models\User;
use App\Services\ProjectService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProjectServiceTest extends TestCase
{
    use RefreshDatabase;

    protected ProjectService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new ProjectService();
    }

    private function makeProfessor(): User
    {
        return User::factory()->create([
            'type'        => UserType::PROFESSOR,
            'is_approved' => true,
        ]);
    }

    public function test_store_creates_project_and_links_to_user(): void
    {
        $professor = $this->makeProfessor();

        $project = $this->service->store([
            'name'       => 'Projeto Novo',
            'start_year' => 2022,
        ], $professor->id, 'Coordenador');

        $this->assertDatabaseHas('projects', [ 'name' => 'Projeto Novo' ]);
        $this->assertDatabaseHas('project_user', [
            'project_id' => $project->id,
            'user_id'    => $professor->id,
            'role'       => 'Coordenador',
        ]);
    }

    public function test_update_changes_project_fields(): void
    {
        $project = Project::factory()->create([ 'name' => 'Nome Antigo' ]);

        $updated = $this->service->update($project, [ 'name' => 'Nome Novo', 'start_year' => 2020 ]);

        $this->assertEquals('Nome Novo', $updated->name);
        $this->assertDatabaseHas('projects', [ 'id' => $project->id, 'name' => 'Nome Novo' ]);
    }

    public function test_delete_for_user_removes_project_when_single_participant(): void
    {
        $professor = $this->makeProfessor();
        $project   = Project::factory()->create();
        $project->participants()->attach($professor->id, [ 'role' => 'Coordenador' ]);

        $this->service->deleteForUser($professor->id, $project->id);

        $this->assertDatabaseMissing('projects', [ 'id' => $project->id ]);
    }

    public function test_delete_for_user_only_detaches_when_multiple_participants(): void
    {
        $professor1 = $this->makeProfessor();
        $professor2 = $this->makeProfessor();
        $project    = Project::factory()->create();
        $project->participants()->attach($professor1->id, [ 'role' => 'Coordenador' ]);
        $project->participants()->attach($professor2->id, [ 'role' => 'Integrante' ]);

        $this->service->deleteForUser($professor1->id, $project->id);

        $this->assertDatabaseHas('projects', [ 'id' => $project->id ]);
        $this->assertDatabaseMissing('project_user', [
            'project_id' => $project->id,
            'user_id'    => $professor1->id,
        ]);
    }

    public function test_delete_all_user_projects_removes_owned_projects(): void
    {
        $professor = $this->makeProfessor();
        $project1  = Project::factory()->create();
        $project2  = Project::factory()->create();
        $project1->participants()->attach($professor->id, [ 'role' => 'Coordenador' ]);
        $project2->participants()->attach($professor->id, [ 'role' => 'Coordenador' ]);

        $count = $this->service->deleteAllUserProjects($professor);

        $this->assertEquals(2, $count);
        $this->assertDatabaseMissing('projects', [ 'id' => $project1->id ]);
        $this->assertDatabaseMissing('projects', [ 'id' => $project2->id ]);
    }

    public function test_get_projects_for_user_returns_only_user_projects(): void
    {
        $professor1 = $this->makeProfessor();
        $professor2 = $this->makeProfessor();

        $project1 = Project::factory()->create();
        $project2 = Project::factory()->create();
        $project1->participants()->attach($professor1->id, [ 'role' => 'Coordenador' ]);
        $project2->participants()->attach($professor2->id, [ 'role' => 'Coordenador' ]);

        $projects = $this->service->getProjectsForUser($professor1->id);

        $this->assertCount(1, $projects);
        $this->assertEquals($project1->id, $projects->first()->id);
    }

    // Regressão: uma PARTICIPACAO-EM-PROJETO pode listar vários projetos, e só o primeiro era importado.
    public function test_import_from_lattes_reads_every_project_of_a_participation(): void
    {
        Storage::fake();
        Storage::put('lattes-files/projetos.xml', <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<CURRICULO-VITAE NUMERO-IDENTIFICADOR="1111111111111111">
  <DADOS-GERAIS>
    <ATUACOES-PROFISSIONAIS>
      <ATUACAO-PROFISSIONAL>
        <ATIVIDADES-DE-PARTICIPACAO-EM-PROJETO>
          <PARTICIPACAO-EM-PROJETO CARGA-HORARIA-SEMANAL="4">
            <PROJETO-DE-PESQUISA NOME-DO-PROJETO="Projeto A" ANO-INICIO="2020"/>
            <PROJETO-DE-PESQUISA NOME-DO-PROJETO="Projeto B" ANO-INICIO="2021"/>
          </PARTICIPACAO-EM-PROJETO>
        </ATIVIDADES-DE-PARTICIPACAO-EM-PROJETO>
      </ATUACAO-PROFISSIONAL>
      <ATUACAO-PROFISSIONAL>
        <ATIVIDADES-DE-PARTICIPACAO-EM-PROJETO>
          <PARTICIPACAO-EM-PROJETO CARGA-HORARIA-SEMANAL="2">
            <PROJETO-DE-PESQUISA NOME-DO-PROJETO="Projeto C" ANO-INICIO="2022"/>
          </PARTICIPACAO-EM-PROJETO>
        </ATIVIDADES-DE-PARTICIPACAO-EM-PROJETO>
      </ATUACAO-PROFISSIONAL>
    </ATUACOES-PROFISSIONAIS>
  </DADOS-GERAIS>
</CURRICULO-VITAE>
XML);
        $professor = $this->makeProfessor();

        $this->service->importFromLattes($professor, 'lattes-files/projetos.xml');

        $this->assertEqualsCanonicalizing(
            ['Projeto A', 'Projeto B', 'Projeto C'],
            $professor->projects()->pluck('name')->all(),
        );
    }

    // Regressão (#342): o papel virava Coordenador se qualquer integrante fosse o responsável.
    public function test_import_from_lattes_sets_coordinator_only_when_the_cv_owner_is_responsible(): void
    {
        Storage::fake();
        Storage::put('lattes-files/papeis.xml', <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<CURRICULO-VITAE NUMERO-IDENTIFICADOR="1111111111111111">
  <DADOS-GERAIS>
    <ATUACOES-PROFISSIONAIS>
      <ATUACAO-PROFISSIONAL>
        <ATIVIDADES-DE-PARTICIPACAO-EM-PROJETO>
          <PARTICIPACAO-EM-PROJETO>
            <PROJETO-DE-PESQUISA NOME-DO-PROJETO="Coordenado por mim" ANO-INICIO="2020">
              <EQUIPE-DO-PROJETO>
                <INTEGRANTES-DO-PROJETO NOME-COMPLETO="Dono do CV" FLAG-RESPONSAVEL="SIM" NRO-ID-CNPQ="1111111111111111"/>
                <INTEGRANTES-DO-PROJETO NOME-COMPLETO="Outra Pessoa" FLAG-RESPONSAVEL="NAO" NRO-ID-CNPQ=""/>
              </EQUIPE-DO-PROJETO>
            </PROJETO-DE-PESQUISA>
            <PROJETO-DE-PESQUISA NOME-DO-PROJETO="Coordenado por outra pessoa" ANO-INICIO="2021">
              <EQUIPE-DO-PROJETO>
                <INTEGRANTES-DO-PROJETO NOME-COMPLETO="Outra Pessoa" FLAG-RESPONSAVEL="SIM" NRO-ID-CNPQ=""/>
                <INTEGRANTES-DO-PROJETO NOME-COMPLETO="Dono do CV" FLAG-RESPONSAVEL="NAO" NRO-ID-CNPQ="1111111111111111"/>
              </EQUIPE-DO-PROJETO>
            </PROJETO-DE-PESQUISA>
          </PARTICIPACAO-EM-PROJETO>
        </ATIVIDADES-DE-PARTICIPACAO-EM-PROJETO>
      </ATUACAO-PROFISSIONAL>
    </ATUACOES-PROFISSIONAIS>
  </DADOS-GERAIS>
</CURRICULO-VITAE>
XML);
        $professor = $this->makeProfessor();

        $this->service->importFromLattes($professor, 'lattes-files/papeis.xml');

        $this->assertEquals(
            ['Coordenado por mim' => 'Coordenador', 'Coordenado por outra pessoa' => 'Integrante'],
            $professor->projects()->get()->pluck('pivot.role', 'name')->all(),
        );
    }
}