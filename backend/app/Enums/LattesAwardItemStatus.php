<?php

namespace App\Enums;

use App\Enums\Traits\EnumHelper;

/**
 * Situação de um item de prêmio do Lattes para o dono do currículo.
 * Qualquer situação registrada faz o item contar como "já existente" nos envios seguintes.
 */
enum LattesAwardItemStatus: string
{
    use EnumHelper;

    /** O item levou o dono a um prêmio (criado, vinculado, acrescentado ou já existente). */
    case IN_AWARD = 'in_award';
    /** O prêmio a revisar a que o item levou foi descartado (RF-16, CA-79). */
    case DISCARDED = 'discarded';
    /** O dono saiu do prêmio a que o item levou (RF-16, CA-82). */
    case DECLINED = 'declined';

    public function label(): string
    {
        return match ($this) {
            self::IN_AWARD => 'No prêmio',
            self::DISCARDED => 'Descartado',
            self::DECLINED => 'Recusado',
        };
    }
}
