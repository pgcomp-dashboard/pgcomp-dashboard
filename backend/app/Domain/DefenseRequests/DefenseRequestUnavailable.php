<?php

namespace App\Domain\DefenseRequests;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** Falha do servidor que a pessoa pode contornar ou relatar (503 com o motivo, não o 500 genérico). */
class DefenseRequestUnavailable extends RuntimeException
{
    public function render(): JsonResponse
    {
        // "error" é o que o front mostra mesmo em 5xx.
        return response()->json(['error' => $this->getMessage(), 'errors' => [['description' => $this->getMessage()]]], 503);
    }
}
