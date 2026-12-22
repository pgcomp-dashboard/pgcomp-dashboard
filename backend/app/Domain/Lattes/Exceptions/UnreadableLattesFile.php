<?php

namespace App\Domain\Lattes\Exceptions;

use Exception;

/**
 * O arquivo enviado não é um currículo que dê para ler (tipo errado, ZIP vazio ou com
 * vários arquivos, XML malformado). A mensagem é técnica e vai só para o log.
 */
class UnreadableLattesFile extends Exception
{
}
