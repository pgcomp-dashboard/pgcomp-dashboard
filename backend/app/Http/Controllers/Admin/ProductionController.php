<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Domain\Lattes\LattesUploadErrors;
use App\Http\Requests\Admin\ImportLattesRequest;
use App\Services\LattesCurriculumUpload;
use App\Services\ProductionService;

class ProductionController extends Controller
{
    private ProductionService $productionService;

    public function __construct(ProductionService $service)
    {
        $this->productionService = $service;
    }

     public function importLattesFile(ImportLattesRequest $request, User $user, LattesCurriculumUpload $upload)
    {
        $path = $request->file('file')->store('lattes-files');

        return response()->json(LattesUploadErrors::guard('file', fn () => $upload->handle($user, $path)), 201);
    }

}
