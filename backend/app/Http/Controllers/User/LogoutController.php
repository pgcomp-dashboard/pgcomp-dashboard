<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Substitui o /api/logout do Fortify, que só encerra a sessão. O login cria token Bearer e
 * sessão por cookie; quando chegam os dois, o Sanctum autentica pela sessão e o
 * currentAccessToken() não é o token. Por isso o token é buscado no cabeçalho.
 */
class LogoutController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $this->revokeBearerToken($request);
        $this->endSession($request);

        return response()->noContent();
    }

    private function revokeBearerToken(Request $request): void
    {
        $token = PersonalAccessToken::findToken((string) $request->bearerToken());
        if ($token === null) {
            return;
        }

        // Só apaga se o token for de quem está saindo.
        $request->user()->tokens()->whereKey($token->getKey())->delete();
    }

    private function endSession(Request $request): void
    {
        if (! $request->hasSession()) {
            return;
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}
