<?php

namespace App\Actions\Fortify;

use App\Rules\Nationality;
use App\Rules\UniqueUserEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\UpdatesUserProfileInformation;

class UpdateUserProfileInformation implements UpdatesUserProfileInformation
{
    /**
     * Validate and update the given user's profile information.
     *
     * @param  mixed  $user
     * @return void
     */
    public function update($user, array $input)
    {
        $input['email'] = strtolower(trim($input['email'] ?? ''));
        $attributes = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'nationality' => Nationality::rules(),

            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                new UniqueUserEmail((int) $user->id),
            ],
            'orcid' => ['nullable', 'string', 'max:255'],
        ])->validateWithBag('updateProfileInformation');
        $attributes['orcid'] = $attributes['orcid'] ?? null;

        if ($input['email'] !== $user->email &&
            $user instanceof MustVerifyEmail) {
            $this->updateVerifiedUser($user, $attributes);
        } else {
            $user->forceFill($attributes)->save();
        }
    }

    /**
     * Update the given verified user's profile information.
     *
     * @param  mixed  $user
     * @return void
     */
    protected function updateVerifiedUser($user, array $attributes)
    {
        $user->forceFill([
            ...$attributes,
            'email_verified_at' => null,
        ])->save();

        $user->sendEmailVerificationNotification();
    }
}
