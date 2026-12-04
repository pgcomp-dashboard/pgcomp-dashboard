<?php

namespace App\Domain\DefenseRequests;

use App\Models\DefenseRequest;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/** A solicitação mudou de estado entre a leitura e a gravação (ex.: dois envios ao mesmo tempo). */
class DefenseRequestConflict extends RuntimeException
{
    /** @param string|null $field "version" = edição simultânea: o front oferece recarregar sem perder o digitado */
    public function __construct(string $message, private ?string $field = null)
    {
        parent::__construct($message);
    }

    /** Conflito se a versão aberta por quem edita não é mais a gravada. */
    public static function assertVersion(DefenseRequest $request, ?int $expected): void
    {
        if ($expected === null || $expected === $request->version) {
            return;
        }
        $who = $request->updatedBy?->name ?? 'outra pessoa';
        $when = $request->updated_at?->timezone(DefenseRequestForms::TIMEZONE)->format('d/m/Y \à\s H:i');

        throw new self("Esta solicitação foi alterada por {$who} em {$when}, depois que você a abriu. Nada do que você fez agora foi salvo.", 'version');
    }

    /** Renderiza antes dos callbacks do Handler (que transformariam em 500). */
    public function render(): JsonResponse
    {
        return response()->json(['errors' => [array_filter(['description' => $this->getMessage(), 'field' => $this->field])]], 409);
    }
}
