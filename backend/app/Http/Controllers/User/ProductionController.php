<?php

namespace App\Http\Controllers\User;

use App\Enums\ProductionSource;
use App\Http\Controllers\Controller;
use App\Http\Requests\User\StoreProductionRequest;
use App\Http\Requests\User\UpdateProductionRequest;
use App\Http\Resources\ProductionResource;
use App\Models\Production;
use App\Services\LattesAwardImporter;
use App\Services\LattesInternationalizationImporter;
use App\Services\ProductionService;
use App\Services\SystemFunctionService;
use Exception;
use Illuminate\Http\Request;
use App\Http\Requests\Admin\ImportLattesRequest;
use App\Enums\UserType;


class ProductionController extends Controller
{
    protected ProductionService $productionService;
    protected SystemFunctionService $systemFunctionService;

    public function __construct(
        ProductionService $productionService,
        SystemFunctionService $systemFunctionService,
    ) {
        $this->productionService = $productionService;
        $this->systemFunctionService = $systemFunctionService;
    }

    public function store(StoreProductionRequest $request)
    {
        $userId = $request->input('users_id') ?? auth()->user()->id;

        $production = $this->productionService->store($request->validated(), $userId);

        return new ProductionResource($production);
    }

    public function destroy(int $id)
    {
        $production = Production::findOrFail($id);

        $this->authorize('delete', $production);

        if ($production->delete()) {
            return response()->json(['message' => 'Produção deletada com sucesso'], 200);
        }
        return response()->json(['message' => 'Erro ao excluir'], 500);
    }


    public function userProductions(Request $request)
    {
        $user = auth()->user();

        $productions = $this->productionService->getProductionsForUser($user->id, $request->all());

        return ProductionResource::collection($productions);
    }

    public function userCreateProduction(StoreProductionRequest $request)
    {
        $userId = auth()->user()->id;

        $data = $request->validated();
        $data['source'] = ProductionSource::MANUAL->value;

        $production = $this->productionService->store($data, $userId);

        return response()->json([
            'data'=> new ProductionResource($production)
        ]);
    }

    public function productionFromDoi(Request $request)
    {
        $userId = auth()->user()->id;
        $doi = $request->input('doi');
        $type = $request->input('type');

        try {
            $result = $this->productionService->createFromDoi($userId, $doi, $type);

            return response()->json([
                'status'=> 201,
                'message'=>"Criado com sucesso",
                'data'=> new ProductionResource($result['production']),
                'publisher_not_found' => $result['publisher_not_found']
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status' => 400,
                'message' => $e->getMessage()
            ], 400);
        }
    }

    public function update(UpdateProductionRequest $request, int $id)
    {
        $production = Production::findOrFail($id);

        $this->authorize('update', $production);

        $updatedProduction = $this->productionService->update($production, $request->validated());

        return new ProductionResource($updatedProduction);
    }

    public function deleteAll()
    {
        $count = $this->productionService->deleteAllUserProductions(auth()->user());

        return response()->json([
            "status" => 200,
            "data" => "Deleted $count productions"
        ]);
    }


    public function importLattesFile(ImportLattesRequest $request, LattesAwardImporter $awardImporter, LattesInternationalizationImporter $internationalizationImporter)
    {
        $user = auth()->user();
        if (
            $user->type === UserType::STUDENT
            && !$this->systemFunctionService->isLattesXmlUploadEnabled()
        ) {
            return response()->json([
                'message' => SystemFunctionService::LATTES_XML_UPLOAD_DISABLED_MESSAGE,
            ], 403);
        }

        $file = $request->file('file');
        $path = $file->store('lattes-files');

        try {
             $data = $this->productionService->importFromLattes($user, $path);
             // Prêmios entram depois de produções e projetos, só por acréscimo (RF-13).
             $awardsSummary = $awardImporter->importFromFile($user, $path);
             $internationalizationSummary = $internationalizationImporter->importFromFile($user, $path);

             $user->update([
                 'lattes_xml_path' => $path,
                 'lattes_xml_uploaded_at' => now(),
             ]);

             return response()->json([
                 'data' => $data,
                 'awards_summary' => $awardsSummary,
                 'internationalization_summary' => $internationalizationSummary['talks'],
                 'internationalization_review_summary' => $internationalizationSummary['reviews'],
             ], 201);
        } catch (Exception $e) {
            return response()->json(['message' => 'Erro ao importar arquivo', 'error' => $e->getMessage()], 500);
        }
    }
}
