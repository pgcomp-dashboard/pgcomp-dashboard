<?php

namespace App\Enums;

use App\Enums\Traits\EnumHelper;

/** Origem do prêmio: como ele entrou no sistema. */
enum AwardSource: string
{
    use EnumHelper;

    case MANUAL = 'manual';
    case SPREADSHEET = 'spreadsheet';
    case LATTES = 'lattes';
    case SOCIAL_MEDIA = 'social_media';

    public function label(): string
    {
        return match ($this) {
            self::MANUAL => 'Cadastro manual',
            self::SPREADSHEET => 'Planilha',
            self::LATTES => 'Currículo Lattes',
            self::SOCIAL_MEDIA => 'Redes sociais',
        };
    }
}
