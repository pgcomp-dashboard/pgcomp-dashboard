<?php

namespace App\Exceptions;

use App\Models\Award;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Recusa de um prêmio por duplicata (sem como confirmar) ou por duplicata parcial
 * (aceita se o cliente reenviar com confirm_similar). Responde 409 no formato de
 * erro da API; o front distingue os dois casos por duplicate_of / similar.
 */
class AwardDuplicate extends RuntimeException
{
    /** @param Collection<int, Award> $similar */
    private function __construct(
        string $message,
        private ?int $duplicateOf = null,
        private ?Collection $similar = null,
        private bool $toReview = false,
    ) {
        parent::__construct($message);
    }

    public static function exact(int $existingAwardId): self
    {
        return new self('Este prêmio já está registrado.', duplicateOf: $existingAwardId);
    }

    /** O prêmio já veio do Lattes e espera a revisão de quem tenta cadastrá-lo. */
    public static function awaitingReview(int $existingAwardId): self
    {
        return new self(
            'Este prêmio já veio do Currículo Lattes e está a revisar. Revise o que já existe em vez de cadastrar outro.',
            duplicateOf: $existingAwardId,
            toReview: true,
        );
    }

    /** @param Collection<int, Award> $similar */
    public static function similar(Collection $similar): self
    {
        return new self(
            'Já existe um prêmio parecido. Confirme se este é outro prêmio.',
            similar: $similar,
        );
    }

    /** Renderiza antes dos callbacks do Handler (que transformariam em 500). */
    public function render(): JsonResponse
    {
        $body = ['errors' => [['description' => $this->getMessage(), 'field' => 'winners']]];

        if ($this->duplicateOf !== null) {
            $body['duplicate_of'] = $this->duplicateOf;
            $body['to_review'] = $this->toReview;
        }

        if ($this->similar !== null) {
            $body['similar'] = $this->similar->map(fn (Award $award) => [
                'id' => $award->id,
                'title' => $award->title,
                'grantor_name' => $award->grantor?->name,
                'year' => $award->year,
                'category_name' => $award->category?->name,
                'to_review' => $award->isToReview(),
                'winners' => $award->winners->map(fn ($w) => [
                    'name' => $w->name,
                    'recipient_type' => $w->recipient_type->value,
                ])->values(),
            ])->values();
        }

        return response()->json($body, 409);
    }
}
