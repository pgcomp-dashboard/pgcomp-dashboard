<?php

namespace App\Actions\Fortify;

use App\Enums\UserType;
use App\Mail\AdminMail;
use App\Mail\RegistrationMail;
use App\Models\User;
use App\Rules\Nationality;
use App\Rules\UniqueUserEmail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * @return \App\Models\User
     */
    public function create(array $input)
    {
        Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'nationality' => Nationality::rules(),
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                new UniqueUserEmail,
            ],
            'password' => $this->passwordRules(),
            'type' => ['required', Rule::in([
                UserType::PROFESSOR->value,
                UserType::ADMIN->value,
            ])],
            'is_external' => ['sometimes', 'boolean'],
            'orcid' => ['sometimes', 'nullable', 'string', 'max:255'],
        ], [
            'type.in' => 'Tipo de usuário inválido para cadastro.',
        ])->validate();

        $type = UserType::from($input['type']);
        $user = new User([
            'name' => $input['name'],
            'nationality' => $input['nationality'] ?? User::DEFAULT_NATIONALITY,
            'email' => strtolower(trim($input['email'])),
            'password' => Hash::make($input['password']),
            'type' => $type,
            'is_external' => $input['is_external'] ?? false,
            'orcid' => $input['orcid'] ?? null,
        ]);

        $user->is_approved = false;
        if ($type === UserType::ADMIN) {
            $user->admin_status = User::STATUS_PENDING;
            $user->admin_requested_at = now();
        }
        $user->save();

        // Cadastro de admin é um pedido de cargo: o e-mail precisa dizer isso.
        $adminMailStatus = $type === UserType::ADMIN ? 'pending' : 'new_registration';
        Mail::to(['pgcomp@ufba.br', 'fdurao@ufba.br', 'dashboardpgcomp@gmail.com'])->send(new AdminMail($user, $adminMailStatus));
        Mail::to($user->email)->send(new RegistrationMail($user, 'new_registration'));

        return $user;
    }
}
