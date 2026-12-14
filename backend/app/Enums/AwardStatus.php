<?php

namespace App\Enums;

use App\Enums\Traits\EnumHelper;

/** Estado do prêmio. O prêmio a revisar fica fora da página pública e dos indicadores. */
enum AwardStatus: string
{
    use EnumHelper;

    case CONFIRMED = 'confirmed';
    case TO_REVIEW = 'to_review';

    public function label(): string
    {
        return match ($this) {
            self::CONFIRMED => 'Confirmado',
            self::TO_REVIEW => 'A revisar',
        };
    }
}
