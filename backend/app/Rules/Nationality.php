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

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! in_array($value, Countries::getNames('pt_BR'), true)) {
            $fail('Selecione um país válido para a nacionalidade.');
        }
    }
}
