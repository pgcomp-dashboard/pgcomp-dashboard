<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Forma de concessão: como o prêmio foi dado (evento, votação, título…). Só a coordenação cria. */
class AwardGrantingType extends Model
{
    protected $fillable = ['name'];

    public function awards(): HasMany
    {
        return $this->hasMany(Award::class, 'granting_type_id');
    }

    /** Ordem alfabética, com "Outro" no fim. */
    public function scopeListed(Builder $query): Builder
    {
        return $query->orderByRaw("name = 'Outro'")->orderBy('name');
    }
}
