<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Uma resposta ao formulário de egressos (App\Domain\Alumni\AlumniSurveyForm).
 */
class AlumniResponse extends Model
{
    protected $fillable = ['user_id', 'full_name', 'ufba_email', 'course', 'end_year', 'data', 'schema_version'];

    protected $casts = ['data' => 'array'];

    /** Só a resposta mais recente de cada egresso (o mesmo `ufba_email`). */
    public function scopeLatestPerAlumnus(Builder $query): Builder
    {
        return $query->whereIn('id', self::query()->selectRaw('max(id)')->groupBy('ufba_email'));
    }
}
