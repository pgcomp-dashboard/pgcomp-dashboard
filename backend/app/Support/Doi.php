<?php

namespace App\Support;

/** DOI num formato único: o mesmo trabalho chega como "10.1/x", "https://doi.org/10.1/x" ou "doi:10.1/x". */
final class Doi
{
    private const PREFIX = 'http://dx.doi.org/';

    /** O que não parece DOI volta como veio, para não perder o que a pessoa digitou. */
    public static function normalize(?string $value): ?string
    {
        $value = trim((string) $value);
        $code = preg_replace('~^(?:https?://|(?:dx\.|www\.)?doi\.org/|doi:|\s)+~i', '', $value);

        if ($code === '') {
            return null;
        }

        return str_starts_with($code, '10.') ? self::PREFIX.$code : $value;
    }
}
