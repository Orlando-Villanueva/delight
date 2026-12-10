<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Services\LocaleResolver;
use App\Services\RegistrationProtectionService;
use Closure;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    public function __construct(private RegistrationProtectionService $protection) {}

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        $this->protection->throttle(request()->ip());

        if (is_string($input['email'] ?? null)) {
            $input['email'] = Str::lower($input['email']);
        }

        Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (User::query()->whereRaw('LOWER(email) = ?', [Str::lower((string) $value)])->exists()) {
                        $fail(__('The email has already been taken.'));
                    }
                },
            ],
            'password' => $this->passwordRules(),
        ])->validate();

        $this->protection->verifyTurnstile($input['cf-turnstile-response'] ?? null);

        return User::create([
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => Hash::make($input['password']),
            'preferred_locale' => app(LocaleResolver::class)->resolve(request()),
        ]);
    }
}
