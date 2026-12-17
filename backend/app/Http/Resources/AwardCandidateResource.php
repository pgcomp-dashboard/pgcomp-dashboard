<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

/** Candidato de "É este prêmio?" (CA-83): só o necessário para reconhecer o prêmio. */
class AwardCandidateResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'grantor_name' => $this->grantor?->name,
            'year' => $this->year,
            'status' => $this->status?->value,
            'category_id' => $this->award_category_id,
            'category_name' => $this->category?->name,
            'winners' => $this->winners->map(fn ($w) => [
                'name' => $w->name,
                'recipient_type' => $w->recipient_type->value,
            ])->values(),
        ];
    }
}
