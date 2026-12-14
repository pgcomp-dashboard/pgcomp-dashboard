<?php

namespace App\Models;

use App\Enums\LattesAwardItemStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Item de prêmio do Lattes de uma pessoa (currículo + ano + nome normalizado),
 * com o prêmio a que ele levou e a situação. Ver docs/adr/0002-importacao-de-premios-do-lattes.md.
 */
class LattesAwardItem extends Model
{
    protected $fillable = ['user_id', 'lattes_id', 'year', 'title_key', 'title', 'award_id', 'status'];

    protected $casts = [
        'year' => 'integer',
        'status' => LattesAwardItemStatus::class,
    ];

    /** Valor de title_key para um nome de prêmio já normalizado. */
    public static function titleKey(string $normalizedTitle): string
    {
        return hash('sha256', $normalizedTitle);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function award(): BelongsTo
    {
        return $this->belongsTo(Award::class);
    }
}
