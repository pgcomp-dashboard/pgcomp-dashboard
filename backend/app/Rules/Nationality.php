<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Symfony\Component\Intl\Countries;

class Nationality implements ValidationRule
{
    public static function rules(): array
    {
        return ['sometimes', 'bail', 'required', 'string', new self];
    }

    /** @return list<string> */
    public static function options(): array
    {
        $countries = Countries::getNames('pt_BR');
        $brazil = $countries['BR'];
        unset($countries['BR']);

        return [$brazil, ...array_values($countries)];
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! in_array($value, self::options(), true)) {
            $fail('Selecione um país válido para a nacionalidade.');
        }
    }
}
