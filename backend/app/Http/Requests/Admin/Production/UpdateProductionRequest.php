<?php

namespace App\Http\Requests\Admin\Production;

use App\Enums\PublisherType;
use App\Enums\ProductionSource;
use App\Http\Requests\Concerns\NormalizesDoi;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rule;

class UpdateProductionRequest extends FormRequest
{
    use NormalizesDoi;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'users_id' => 'sometimes|exists:users,id',
            'title' => 'sometimes|string|max:500',
            'year' => 'sometimes|integer',
            'publisher_type' => ['sometimes', new Enum(PublisherType::class)],
            'publisher_id' => 'nullable|exists:publishers,id',
            'doi' => [
                'nullable',
                'string',
                Rule::unique('productions', 'doi')->ignore($this->route('production') ?? $this->route('productions')),
            ],
            'nature' => 'nullable|string',
            'source' => ['sometimes', new Enum(ProductionSource::class)],
        ];
    }
}
