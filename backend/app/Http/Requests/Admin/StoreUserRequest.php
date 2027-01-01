<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserType;
use App\Rules\Nationality;
use App\Rules\UniqueUserEmail;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'name' => 'required|string|max:255',
            'type' => ['required', Rule::enum(UserType::class)],
            'nationality' => Nationality::rules(),
            'email' => ['required', 'string', 'email:rfc', 'max:255', new UniqueUserEmail()],
            'password' => 'required|string|min:8',
            'orcid' => 'nullable|string|max:255',
            'is_external' => 'sometimes|boolean',
        ];
    }
}
