<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Resources\Json\JsonResource;

class AccreditationRankingResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function toArray($request)
    {
        return [
            'user_id' => $this->user_id,
            'name' => $this->name,
            'category' => $this->category,
            'pq' => (bool) $this->pq,
            'is_senior' => (bool) $this->is_senior,
            'lattes_url' => $this->lattes_url,
            'lattes_xml_uploaded_at' => $this->lattes_xml_uploaded_at,
            'total_score' => (float) $this->total_score,
            'a1_a4_count' => (int) $this->a1_a4_count,
            'a1_a2_count' => (int) $this->a1_a2_count,
            'is_accredited' => (bool) $this->is_accredited,
            'reasons' => $this->reasons,
            'status_hints' => $this->status_hints,
            'qualis_breakdown' => $this->qualis_breakdown,
            'qualis_breakdown_a1a2' => $this->qualis_breakdown_a1a2
        ];
    }
}
