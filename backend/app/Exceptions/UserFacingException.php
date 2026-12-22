<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;
use Throwable;

/**
 * Erro com mensagem escrita para quem usa o sistema. O Handler só repassa a mensagem destas
 * exceções e das que têm render próprio; de qualquer outra devolve uma mensagem genérica,
 * porque a mensagem técnica pode trazer SQL, caminhos e nomes de tabela.
 */
class UserFacingException extends Exception
{
    public function __construct(string $message, private int $status = 422, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function render(): JsonResponse
    {
        return Handler::errorResponse($this->getMessage(), $this->status);
    }
}
