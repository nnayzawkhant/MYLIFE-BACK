<?php

namespace App\Repositories\Contracts;

use App\Models\User;
use App\Models\UserProfile;

interface ProfileRepositoryInterface
{
    public function getOrCreateFor(User $user): UserProfile;
    public function update(UserProfile $profile, array $attributes): UserProfile;
}
