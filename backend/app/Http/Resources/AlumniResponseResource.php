<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class AlumniResponseResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'full_name' => $this->full_name,
            'ufba_email' => $this->ufba_email,
            'course' => $this->course,
            'end_year' => $this->end_year,
            'schema_version' => $this->schema_version,
            'submitted_at' => $this->created_at?->toIso8601String(),
            // Falso quando o mesmo egresso respondeu de novo depois: só a mais recente entra nos indicadores.
            'is_latest' => (bool) $this->is_latest,
            // Chave `answers`: uma chave `data` impediria o Laravel de embrulhar a resposta.
            'answers' => $this->data,
        ];
    }
}
