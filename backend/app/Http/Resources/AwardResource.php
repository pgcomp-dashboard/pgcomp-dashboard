<?php

namespace App\Http\Resources;

use App\Enums\AwardSource;
use Illuminate\Http\Resources\Json\JsonResource;

class AwardResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'granting_type_id' => $this->granting_type_id,
            'grantor_id' => $this->grantor_id,
            'granting_type_name' => $this->grantingType?->name,
            'grantor_name' => $this->grantor?->name,
            'winners' => $this->whenLoaded('winners', fn () => $this->winners->map(fn ($w) => [
                'id' => $w->id,
                'user_id' => $w->user_id,
                'name' => $w->name,
                'recipient_type' => $w->recipient_type->value,
            ])->values()),
            'year' => $this->year,
            'scope' => $this->scope?->value,
            'category_id' => $this->award_category_id,
            'category_name' => $this->whenLoaded('category', fn () => $this->category?->name),
            'description' => $this->description,
            'url' => $this->url,
            'attachment_name' => $this->attachment_name,
            'source' => $this->source?->value,
            'source_label' => $this->source?->label(),
            // Só na coordenação. No Lattes a referência é o currículo, não um post.
            'post_url' => $this->when(
                $request->is('api/admin/*'),
                fn () => $this->source === AwardSource::LATTES ? null : $this->source_reference,
            ),
            'status' => $this->status?->value,
            // O que falta para confirmar um prêmio a revisar; vazio nos confirmados.
            'missing_fields' => $this->missingFields(),
            // Só em "Meus prêmios": a importação do Lattes incluiu o usuário e ele ainda não deu ciência.
            'inclusion_notice' => $this->whenHas('inclusion_notice', fn ($value) => (bool) $value),
            'possible_duplicate_of' => $this->possible_duplicate_of,
            'claimable_winner_id' => $this->whenHas('claimable_winner_id'),
            'submitted_by' => $this->whenLoaded('user', fn () => $this->user ? [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
            ] : null),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
