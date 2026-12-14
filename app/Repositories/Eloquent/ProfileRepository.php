<?php

namespace App\Repositories\Eloquent;

use App\Models\User;
use App\Models\UserProfile;
use App\Repositories\Contracts\ProfileRepositoryInterface;

class ProfileRepository implements ProfileRepositoryInterface
{
    public function getOrCreateFor(User $user): UserProfile
    {
        return $user->profile()->firstOrCreate([], [
            'display_name' => $user->name,
            'timezone' => 'Asia/Yangon',
        ]);
    }

    public function update(UserProfile $profile, array $attributes): UserProfile
    {
        $profile->fill($attributes)->save();

        return $profile->refresh();
    }
}
