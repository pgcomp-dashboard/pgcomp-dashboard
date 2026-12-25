<?php

namespace App\Http\Responses;

use Laravel\Fortify\Http\Responses\ProfileInformationUpdatedResponse as FortifyProfileInformationUpdatedResponse;

class ProfileInformationUpdatedResponse extends FortifyProfileInformationUpdatedResponse
{
    public function toResponse($request)
    {
        if ($request->wantsJson()) {
            return response()->json([
                'nationality' => $request->user()->nationality,
            ]);
        }

        return parent::toResponse($request);
    }
}
