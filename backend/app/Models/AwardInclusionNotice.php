<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Inclusão sem ciência: a importação do Lattes vinculou ou acrescentou a pessoa num
 * prêmio confirmado, e ela ainda não deu "Entendi" (CA-72).
 */
class AwardInclusionNotice extends Model
{
    protected $fillable = ['user_id', 'award_id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function award(): BelongsTo
    {
        return $this->belongsTo(Award::class);
    }
}
