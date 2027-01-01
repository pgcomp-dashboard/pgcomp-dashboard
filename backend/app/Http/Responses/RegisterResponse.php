<?php

namespace App\Http\Responses;

use Laravel\Fortify\Http\Responses\RegisterResponse as FortifyRegisterResponse;

class RegisterResponse extends FortifyRegisterResponse
{
    public function toResponse($request)
    {
        if ($request->wantsJson()) {
            return response()->json([
                'nationality' => $request->user(config('fortify.guard'))->nationality,
            ], 201);
        }

        return parent::toResponse($request);
    }
}
