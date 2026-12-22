<?php

namespace App\Http\Controllers;

use App\Http\Resources\PublicAwardResource;
use App\Http\Resources\PublicInternationalizationActionResource;
use App\Models\Award;
use App\Models\InternationalizationAction;
use App\Rules\Nationality;
use Illuminate\Http\JsonResponse;

/**
 * Listagens abertas, para quem não está logado. Somente leitura.
 */
class PublicController extends Controller
{
    public function nationalities(): JsonResponse
    {
        return response()->json(['data' => Nationality::options()]);
    }

    public function awards()
    {
        // Prêmio a revisar nunca aparece na página pública (CA-69).
        $awards = Award::with('category', 'winners')
            ->confirmed()
            ->orderByDesc('year')
            ->orderByDesc('id')
            ->get();

        return PublicAwardResource::collection($awards);
    }

    public function internationalization()
    {
        $actions = InternationalizationAction::with('category')
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->get();

        return PublicInternationalizationActionResource::collection($actions);
    }
}
