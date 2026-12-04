<?php

namespace App\Support;

/**
 * ORCID iD: aceita o número (com ou sem hífens) ou o link orcid.org, confere o dígito
 * (ISO 7064 mod 11-2) e devolve sempre 0000-0002-1825-0097.
 */
class Orcid
{
    /** Preenchido pelo cadastro de docentes quando não há ORCID: vale como vazio. */
    private const PLACEHOLDER = '0000000000000000';

    private const FORMAT = '~^(?:(?:https?://)?(?:www\.)?orcid\.org/)?(\d{4})-?(\d{4})-?(\d{4})-?(\d{3}[\dX])/?$~i';

    /** @return string|null|false normalizado; null = vazio; false = inválido */
    public static function parse(mixed $value): string|null|false
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }
        if (! is_string($value) || ! preg_match(self::FORMAT, trim($value), $m)) {
            return false;
        }
        $digits = strtoupper($m[1].$m[2].$m[3].$m[4]);
        if ($digits === self::PLACEHOLDER) {
            return null;
        }

        return self::checkDigit(substr($digits, 0, 15)) === $digits[15] ? implode('-', str_split($digits, 4)) : false;
    }

    /** Normalizado, ou null se vazio/inválido (dados que já estavam no cadastro). */
    public static function normalize(mixed $value): ?string
    {
        return self::parse($value) ?: null;
    }

    private static function checkDigit(string $base): string
    {
        $total = 0;
        foreach (str_split($base) as $digit) {
            $total = ($total + (int) $digit) * 2;
        }
        $result = (12 - $total % 11) % 11;

        return $result === 10 ? 'X' : (string) $result;
    }
}
