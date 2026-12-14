<?php

namespace App\Services\Auth;

use App\Repositories\Contracts\AuthRepositoryInterface;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthService
{
    public function __construct(private readonly AuthRepositoryInterface $users) {}

    public function register(array $attributes): array
    {
        $attributes['status'] = 'active';
        $user = $this->users->create($attributes);
        $token = $user->createToken('mobile')->plainTextToken;

        return [$user, $token];
    }

    public function login(string $login, string $password): array
    {
        $user = $this->users->findForLogin($login);

        if (! $user
            || $user->status !== 'active'
            || ! Hash::check($password, $user->password)
        ) {
            throw ValidationException::withMessages([
                'login' => ['The provided credentials are incorrect.'],
            ]);
        }

        $token = $user->createToken('mobile')->plainTextToken;

        return [$user, $token];
    }
}
