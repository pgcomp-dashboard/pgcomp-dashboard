<?php

namespace Tests\Feature\Concerns;

/** XML mínimo do Lattes com a seção de prêmios, para os testes de prêmios do Lattes. */
trait BuildsLattesAwardsXml
{
    /** @param list<array<string, string>> $items atributos de PREMIO-TITULO */
    protected function lattesXml(array $items, string $lattesId, string $name): string
    {
        $awards = implode("\n", array_map(function (array $item) {
            return '<PREMIO-TITULO ' . implode(' ', array_map(
                fn ($k, $v) => $k . '="' . htmlspecialchars($v, ENT_QUOTES | ENT_XML1) . '"',
                array_keys($item),
                $item,
            )) . '/>';
        }, $items));

        return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<CURRICULO-VITAE NUMERO-IDENTIFICADOR="{$lattesId}" DATA-ATUALIZACAO="01022025" HORA-ATUALIZACAO="101010">
  <DADOS-GERAIS NOME-COMPLETO="{$name}">
    <PREMIOS-TITULOS>
      {$awards}
    </PREMIOS-TITULOS>
  </DADOS-GERAIS>
</CURRICULO-VITAE>
XML;
    }

    protected function lattesItem(string $title, int|string $year = 2024, string $promoter = 'SBC'): array
    {
        return [
            'NOME-DO-PREMIO-OU-TITULO' => $title,
            'NOME-DA-ENTIDADE-PROMOTORA' => $promoter,
            'ANO-DA-PREMIACAO' => (string) $year,
            'NOME-DO-PREMIO-OU-TITULO-INGLES' => '',
        ];
    }
}
