<?php

namespace App\Http\Requests\Concerns;

use App\Support\Doi;

/** Antes da validação, para a regra `unique` comparar o DOI no formato em que ele é gravado. */
trait NormalizesDoi
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('doi'))) {
            $this->merge(['doi' => Doi::normalize($this->input('doi'))]);
        }
    }
}
