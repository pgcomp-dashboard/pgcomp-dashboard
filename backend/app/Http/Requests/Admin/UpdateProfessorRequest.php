<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserCategory;
use App\Rules\Nationality;
use App\Rules\UniqueUserEmail;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class UpdateProfessorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
         $userId = $this->route('professor');

         return [
            'name'  => 'sometimes|string|max:255',
            'nationality' => Nationality::rules(),
            'email' => [
                'sometimes',
                'email',
                new UniqueUserEmail((int) $userId),
            ],
            'siape' => [
                'sometimes',
                'integer',
                Rule::unique('users', 'siape')->ignore($userId),
            ],
            'category' => [
                'sometimes',
                new Enum(UserCategory::class),
            ],
            "lattes_url" => 'sometimes|url|nullable',
            "orcid" => 'sometimes|string|nullable',
            'is_admin' => 'sometimes|boolean',
            'pq' => 'sometimes|boolean|nullable',
            'is_senior' => 'sometimes|boolean|nullable',
            'is_external' => 'sometimes|boolean',
        ];
    }
}
