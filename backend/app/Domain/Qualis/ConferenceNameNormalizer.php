<?php

namespace App\Domain\Qualis;

use Illuminate\Support\Str;

/**
 * Nome de conferência sem o que muda a cada edição ("25th", "XXI", "2013", "(SBSI 2025)").
 *
 * O Qualis é da conferência, não da edição: o mesmo evento chega do Lattes como
 * "25th International Conference on X" e está cadastrado como "International Conference on X".
 * A limpeza é conservadora de propósito: Conference, Workshop, Symposium, International e o tema
 * ficam, porque tirá-los juntaria eventos diferentes (ex.: um workshop e a conferência principal).
 */
final class ConferenceNameNormalizer
{
    private const ORDINAL_WORDS = 'first|second|third|fourth|fifth|sixth|seventh|eighth|ninth|tenth|eleventh|twelfth'
        .'|thirteenth|fourteenth|fifteenth|sixteenth|seventeenth|eighteenth|nineteenth|twentieth';

    /** Patrocinador e "anual" não distinguem o evento: "IEEE X" e "X" são a mesma conferência. */
    private const SPONSOR_WORDS = 'ieee|acm|ifip|annual';

    /** Nome dos anais no lugar do evento: "Proceedings of the X" é a conferência X. */
    private const PROCEEDINGS_PREFIX = '(?:proceedings|proc)\s+of|anais\s+d[eoa]s?';

    /** Romano só até L (50): acima disso viraria sigla ("MDC", "ML"). */
    private const ROMAN_UP_TO_50 = '(?=[lxvi])l?x{0,3}(?:ix|iv|v?i{0,3})';

    public static function normalize(?string $name): string
    {
        if ($name === null || trim($name) === '') {
            return '';
        }

        // Antes do ascii, que transforma "º" e "°" em letras.
        $text = preg_replace('/\d+\s?[ºª°]\.?/u', ' ', $name);
        $text = Str::lower(Str::ascii($text));

        $text = preg_replace('/\([^)]*\)/', ' ', $text);
        $text = preg_replace("/(?<!\d)(?:19|20)\d{2}(?!\d)|'\d{2}\b/", ' ', $text);
        $text = preg_replace('/\b\d+\s?(?:st|nd|rd|th)\b|\b\d+[oa]\.?(?=\s)/', ' ', $text);
        $text = preg_replace('/\b(?:'.self::ORDINAL_WORDS.'|'.self::SPONSOR_WORDS.')\b/', ' ', $text);
        $text = preg_replace('/[^a-z0-9]+/', ' ', $text);
        $text = preg_replace('/^\s*(?:'.self::PROCEEDINGS_PREFIX.')\s+/', '', $text);
        $text = preg_replace('/^\s*(?:the\s+)?(?:'.self::ROMAN_UP_TO_50.')?\s+/', '', ' '.$text.' ');
        $text = preg_replace('/^the\s+/', '', trim($text));

        return trim(preg_replace('/\s+/', ' ', $text));
    }
}
