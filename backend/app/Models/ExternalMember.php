<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Membro externo de banca (cadastro reaproveitável; sem login e sem CPF/Passaporte). */
class ExternalMember extends Model
{
    protected $fillable = ['name', 'affiliation', 'lattes', 'email', 'orcid', 'created_by_user_id'];

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** Como entra numa vaga da banca. */
    public function toMember(): array
    {
        return [
            'user_id' => null,
            'external_member_id' => $this->id,
            'name' => $this->name,
            'affiliation' => $this->affiliation,
            'lattes' => $this->lattes,
            'email' => $this->email,
            'orcid' => $this->orcid,
        ];
    }
}
