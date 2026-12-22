<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\User;
use App\Services\ProjectService;
use App\Domain\Lattes\LattesUploadErrors;
use App\Http\Requests\Admin\ImportLattesRequest;
use Illuminate\Http\Request;

class ProjectController extends Controller
{
    private ProjectService $projectService;

    public function __construct(ProjectService $service)
    {
        $this->projectService = $service;
    }

    /**
     * Import projects from Lattes XML/ZIP file.
     */
    public function importLattesFile(ImportLattesRequest $request, User $user)
    {
        $path = $request->file('file')->store('lattes-files');
        $data = LattesUploadErrors::guard('file', fn () => $this->projectService->importFromLattes($user, $path));

        return response()->json(['data' => $data], 201);
    }

    /**
     * List all projects of a professor.
     */
    public function index(User $professor)
    {
        $projects = $this->projectService->getProjectsForUser($professor->id);
        return response()->json(['data' => $projects]);
    }

    /**
     * Store a new project for a professor.
     */
    public function store(Request $request, User $professor)
    {
        $validated = $request->validate(Project::creationRules());

        $project = $this->projectService->store($validated, $professor->id, $request->input('role', 'Integrante'));

        return response()->json(['data' => $project], 201);
    }

    /**
     * Update a project of a professor.
     */
    public function update(Request $request, User $professor, Project $project)
    {
        $validated = $request->validate(Project::creationRules());

        $updated = $this->projectService->update($project, $validated);

        return response()->json(['data' => $updated]);
    }

    /**
     * Delete a project of a professor.
     */
    public function destroy(User $professor, Project $project)
    {
        $this->projectService->deleteForUser($professor->id, $project->id);

        return response()->json(['message' => 'Projeto deletado com sucesso'], 200);
    }

    /**
     * Delete all projects of a professor.
     */
    public function destroyAll(User $professor)
    {
        $this->projectService->deleteAllUserProjects($professor);

        return response()->json(['message' => 'Projetos deletados com sucesso'], 200);
    }
}