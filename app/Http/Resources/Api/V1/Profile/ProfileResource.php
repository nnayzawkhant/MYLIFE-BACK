<?php

namespace App\Http\Resources\Api\V1\Profile;

use App\Models\UserProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin UserProfile */
class ProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $this->user;

        return [
            'id' => $this->uuid,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'display_name' => $this->display_name ?: $user->name,
            'date_of_birth' => $this->date_of_birth?->toDateString(),
            'gender' => $this->gender,
            'email' => $user->email,
            'phone' => $user->phone,
            'bio' => $this->bio,
            'address' => $this->address,
            'city' => $this->city,
            'country' => $this->country,
            'timezone' => $this->timezone,
            'avatar_url' => $this->avatar_path ? '/api/v1/profile/photo' : null,
            'avatar_version' => $this->avatar_path === null
                ? null
                : hash('sha256', $this->avatar_path),
        ];
    }
}
