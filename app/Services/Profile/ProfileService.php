<?php

namespace App\Services\Profile;

use App\Models\User;
use App\Models\UserProfile;
use App\Repositories\Contracts\ProfileRepositoryInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ProfileService
{
    public function __construct(private readonly ProfileRepositoryInterface $profiles)
    {
    }

    public function get(User $user): UserProfile
    {
        return $this->profiles->getOrCreateFor($user);
    }

    public function update(User $user, array $attributes): UserProfile
    {
        return DB::transaction(function () use ($user, $attributes): UserProfile {
            $profile = $this->profiles->getOrCreateFor($user);
            $profile = $this->profiles->update($profile, $attributes);

            if (isset($attributes['display_name']) && $attributes['display_name'] !== '') {
                $user->forceFill(['name' => $attributes['display_name']])->save();
            }

            return $profile;
        });
    }

    public function uploadPhoto(User $user, UploadedFile $photo): UserProfile
    {
        $profile = $this->profiles->getOrCreateFor($user);
        $oldPath = $profile->avatar_path;
        $newPath = $photo->store('profile-photos', 'local');

        try {
            $profile->forceFill(['avatar_path' => $newPath])->save();
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($newPath);
            throw $exception;
        }

        if ($oldPath !== null) {
            Storage::disk('local')->delete($oldPath);
        }

        return $profile->refresh();
    }

    public function removePhoto(User $user): UserProfile
    {
        $profile = $this->profiles->getOrCreateFor($user);
        $oldPath = $profile->avatar_path;
        $profile->forceFill(['avatar_path' => null])->save();

        if ($oldPath !== null) {
            Storage::disk('local')->delete($oldPath);
        }

        return $profile->refresh();
    }

    public function changePassword(User $user, string $current, string $password): void
    {
        if (! Hash::check($current, $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['The current password is incorrect.'],
            ]);
        }

        if (Hash::check($password, $user->password)) {
            throw ValidationException::withMessages([
                'password' => ['The new password must be different from the current password.'],
            ]);
        }

        $user->forceFill(['password' => $password])->save();
        $currentTokenId = $user->currentAccessToken()?->getKey();
        $tokens = $user->tokens();
        if ($currentTokenId !== null) {
            $tokens->where('id', '!=', $currentTokenId);
        }
        $tokens->delete();
    }
}
