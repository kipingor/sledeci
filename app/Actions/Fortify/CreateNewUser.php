<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use App\Support\InitialSetup;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * The first user to register on a fresh installation becomes the
     * super admin. A cache lock stops two simultaneous registrations
     * from both being promoted.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
        ])->validate();

        return Cache::lock('sledeci:first-user-registration', 10)->block(5, function () use ($input) {
            return DB::transaction(function () use ($input) {
                $isFirstUser = InitialSetup::needsSuperAdmin();

                $user = User::create([
                    'name' => $input['name'],
                    'email' => $input['email'],
                    'password' => $input['password'],
                ]);

                if ($isFirstUser) {
                    $user->assignRole(InitialSetup::superAdminRole());

                    // A fresh install may not have mail configured yet, so
                    // the owner must not be locked out by email verification.
                    $user->forceFill(['email_verified_at' => now()])->save();
                }

                return $user;
            });
        });
    }
}