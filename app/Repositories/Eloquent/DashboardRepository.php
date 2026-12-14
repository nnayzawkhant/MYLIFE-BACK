<?php

namespace App\Repositories\Eloquent;

use App\Models\User;
use App\Repositories\Contracts\DashboardRepositoryInterface;

class DashboardRepository implements DashboardRepositoryInterface
{
    public function getUserContext(User $user): array
    {
        $user->loadMissing(['profile', 'preferences']);
        $profile = $user->profile;
        $preferences = $user->preferences;

        return [
            'name' => $profile?->display_name ?: $user->name,
            'avatar_url' => $profile?->avatar_path === null
                ? null
                : '/api/v1/profile/photo',
            'avatar_version' => $profile?->avatar_path === null
                ? null
                : hash('sha256', $profile->avatar_path),
            'timezone' => $preferences?->timezone
                ?? $profile?->timezone
                ?? 'Asia/Yangon',
            'currency' => $preferences?->currency ?? 'MMK',
        ];
    }
}
