<?php

namespace App\Enums;

use App\Enums\Traits\EnumHelper;

/**
 * O que a importação fez com um item de prêmio do Lattes. Os valores são as categorias do
 * resumo (CA-56), e a ordem dos casos é a das colunas da carga inicial.
 */
enum LattesAwardOutcome: string
{
    use EnumHelper;

    case CREATED_TO_REVIEW = 'created_to_review';
    case LINKED = 'linked';
    case ADDED = 'added';
    case ALREADY_EXISTING = 'already_existing';
    case IGNORED = 'ignored';

    public function label(): string
    {
        return match ($this) {
            self::CREATED_TO_REVIEW => 'Criado a revisar',
            self::LINKED => 'Vinculado',
            self::ADDED => 'Acrescentado',
            self::ALREADY_EXISTING => 'Já existente',
            self::IGNORED => 'Ignorado',
        };
    }
}
