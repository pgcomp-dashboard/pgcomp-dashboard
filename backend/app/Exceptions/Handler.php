<?php

namespace App\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Log;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * A list of the exception types that are not reported.
     *
     * @var array<int, class-string<Throwable>>
     */
    protected $dontReport = [
        ValidationException::class,
        AuthorizationException::class,
        AuthenticationException::class,
        // Respostas esperadas da solicitação de banca (403/409 com o motivo), não falhas.
        \App\Domain\DefenseRequests\DefenseRequestDenied::class,
        \App\Domain\DefenseRequests\DefenseRequestConflict::class,
        \App\Domain\DefenseRequests\DefenseRequestUnavailable::class,
        // Prêmio recusado por duplicata ou duplicata parcial (409), não falha.
        AwardDuplicate::class,
        // Quem lança registra antes a causa, se houver uma que importe.
        UserFacingException::class,
    ];

    public const INTERNAL_ERROR_MESSAGE = 'Erro interno do servidor. Tente novamente mais tarde.';

    /**
     * A list of the inputs that are never flashed for validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     *
     * @return void
     */
    public function register()
    {
        $this->reportable(function (Throwable $e) {
            if ($this->shouldReport($e)) {
                Log::error(
                    'Unhandled Exception: '.$e->getMessage(),
                    ['exception' => $e]
                );
            }
        });

        // Cada mensagem leva o campo de origem: o front marca o campo certo em vez de só listar.
        $this->renderable(function (ValidationException $e) {
            $errors = [];
            foreach ($e->validator->errors()->messages() as $field => $messages) {
                foreach ($messages as $message) {
                    $errors[] = ['description' => $message, 'field' => $field];
                }
            }

            return response()->json(['errors' => $errors], 422);
        });

        $this->renderable(function (AuthenticationException $e) {
            return response()->json(
                ['errors' => [
                    ['description' => 'Sua sessão expirou. Entre novamente para continuar.'],
                ]],
                401,
            );
        });

        // Inclui o AuthorizationException, que o Laravel converte em 403 antes destes callbacks.
        // A mensagem vem do status: a da exceção é técnica (a do 405 traz a rota) ou em inglês.
        $this->renderable(function (HttpExceptionInterface $e) {
            return self::errorResponse(self::httpStatusMessage($e->getStatusCode()), $e->getStatusCode(), $e->getHeaders());
        });

        // Só a mensagem de UserFacingException (ou de exceção com render próprio) chega ao usuário.
        $this->renderable(function (Throwable $e) {
            return self::errorResponse(self::INTERNAL_ERROR_MESSAGE, 500);
        });
    }

    /** Em 5xx o front só mostra o campo "error" (parseApiError); nos demais, "errors". */
    public static function errorResponse(string $message, int $status, array $headers = []): JsonResponse
    {
        $body = ['errors' => [['description' => $message]]];
        if ($status >= 500) {
            $body['error'] = $message;
        }

        return response()->json($body, $status, $headers);
    }

    private static function httpStatusMessage(int $status): string
    {
        return match ($status) {
            400 => 'Não foi possível entender a requisição. Atualize a página e tente de novo.',
            403 => 'Não autorizado',
            404 => 'Registro não encontrado. Ele pode ter sido removido; atualize a página.',
            405 => 'Operação não permitida.',
            413 => 'O arquivo enviado é grande demais.',
            419 => 'Sua sessão expirou. Entre novamente para continuar.',
            429 => 'Muitas tentativas. Aguarde um pouco e tente novamente.',
            503 => 'O sistema está em manutenção. Tente de novo em alguns minutos.',
            default => $status >= 500 ? self::INTERNAL_ERROR_MESSAGE : 'Não foi possível concluir a operação.',
        };
    }
}
