<?php

namespace App\Repositories\Contracts;

use App\Models\User;

interface AuthRepositoryInterface
{
    public function findForLogin(string $login): ?User;
    public function findByEmail(string $email): ?User;
    public function create(array $attributes): User;
}
