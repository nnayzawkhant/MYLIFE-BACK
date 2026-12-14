<?php

namespace App\Repositories\Contracts;

use App\Models\User;

interface DashboardRepositoryInterface
{
    /**
     * @return array{name: string, avatar_url: ?string, avatar_version: ?string, timezone: string, currency: string}
     */
    public function getUserContext(User $user): array;
}
