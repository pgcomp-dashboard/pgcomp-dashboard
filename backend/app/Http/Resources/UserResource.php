<?php

namespace App\Http\Resources;

use App\Enums\UserType;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\User
 */
class UserResource extends JsonResource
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
            'id' => $this->id,
            'name' => $this->name,
            'nationality' => $this->nationality,
            'type' => $this->type,
            'category' => $this->category,
            'email' => $this->email,
            'secondary_email' => $this->secondaryEmail?->email,
            'is_admin' => $this->is_admin,
            'is_approved' => $this->is_approved,
            'is_external' => $this->is_external,
                        'admin_status' => $this->admin_status,
                        'registration_requested_at' => $this->registration_requested_at,
            'registration' => $this->registration,
            'siape' => $this->siape,
            'course_id' => $this->course_id,
            'area_id' => $this->area_id,
            'lattes_url' => $this->lattes_url,
            'orcid' => $this->orcid,
            'pq' => $this->pq,
            'is_senior' => $this->is_senior,
            'defended_at' => $this->defended_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'lattes_updated_at' => $this->lattes_updated_at,
            'lattes_xml_uploaded_at' => $this->lattes_xml_uploaded_at,

            // Student specific fields
            $this->mergeWhen($this->type === UserType::STUDENT, [
                'registration' => $this->registration,
                'defended_at' => $this->defended_at,
                'course' => $this->whenLoaded('course'),
                'area' => $this->whenLoaded('area'),
            ]),

            // Professor/Manager specific fields
            $this->mergeWhen($this->type !== UserType::STUDENT, [
                'siape' => $this->siape,
                'is_admin' => $this->is_admin,
                'pq' => $this->pq,
                'is_senior' => $this->is_senior,
            ]),
        ];
    }
}
