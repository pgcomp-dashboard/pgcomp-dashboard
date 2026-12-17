<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Concedente: evento, instituição ou grupo que deu o prêmio. Qualquer usuário aprovado pode acrescentar. */
class AwardGrantor extends Model
{
    protected $fillable = ['name'];

    public function awards(): HasMany
    {
        return $this->hasMany(Award::class, 'grantor_id');
    }

    public function scopeListed(Builder $query): Builder
    {
        return $query->orderBy('name');
    }
}
