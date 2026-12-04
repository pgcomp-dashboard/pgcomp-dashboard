<?php

namespace App\Enums;

enum StudentDefenseStatus: string
{
    case CONCLUIDO = 'CONCLUIDO';
    case ATRASADO = 'ATRASADO';
    case ANO_LIMITE = 'ANO_LIMITE';
    case NO_PRAZO = 'NO_PRAZO';
    case INDEFINIDO = 'INDEFINIDO';
}
