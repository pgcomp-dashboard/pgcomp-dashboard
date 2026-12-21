<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Exception;
use App\Http\Requests\Admin\ImportLattesRequest;
use App\Services\LattesAwardImporter;
use App\Services\LattesInternationalizationImporter;
use App\Services\ProductionService;

class ProductionController extends Controller
{
    private ProductionService $productionService;

    public function __construct(ProductionService $service)
    {
        $this->productionService = $service;
    }

     public function importLattesFile(ImportLattesRequest $request, User $user, LattesAwardImporter $awardImporter, LattesInternationalizationImporter $internationalizationImporter)
    {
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
