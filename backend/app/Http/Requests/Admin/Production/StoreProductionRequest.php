<?php

namespace App\Http\Requests\Admin\Production;

use App\Enums\PublisherType;
use App\Enums\ProductionSource;
use App\Http\Requests\Concerns\NormalizesDoi;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class StoreProductionRequest extends FormRequest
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
            'title' => 'required|string|max:500',
            'year' => 'required|integer',
            'publisher_type' => ['required', new Enum(PublisherType::class)],
            'publisher_id' => 'nullable|exists:publishers,id',
            'doi' => 'nullable|string|unique:productions,doi',
            'nature' => 'nullable|string',
            'source' => ['sometimes', new Enum(ProductionSource::class)],
        ];
    }
}
