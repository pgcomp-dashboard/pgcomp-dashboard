<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Docente ou discente escolhível como premiado; `related` marca orientador e orientandos. */
class AwardPersonResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'type' => $this->type->value,
            'related' => (bool) $this->related,
        ];
    }
}
