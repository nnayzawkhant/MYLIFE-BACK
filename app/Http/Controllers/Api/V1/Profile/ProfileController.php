<?php

namespace App\Http\Controllers\Api\V1\Profile;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Profile\ChangePasswordRequest;
use App\Http\Requests\Api\V1\Profile\UpdateProfilePhotoRequest;
use App\Http\Requests\Api\V1\Profile\UpdateProfileRequest;
use App\Http\Resources\Api\V1\Profile\AccountResource;
use App\Http\Resources\Api\V1\Profile\ProfileResource;
use App\Models\User;
use App\Services\Profile\ProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProfileController extends Controller
{
    public function __construct(private readonly ProfileService $profiles)
    {
    }

    public function show(Request $request): JsonResponse
    {
        $profile = $this->profiles->get($request->user());

        return $this->success(new ProfileResource($profile->load('user')), 'Profile retrieved successfully');
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $profile = $this->profiles->update($request->user(), $request->validated());

        return $this->success(new ProfileResource($profile->load('user')), 'Profile updated successfully');
    }

    public function account(Request $request): JsonResponse
    {
        return $this->success(new AccountResource($request->user()), 'Account information retrieved successfully');
    }

    public function uploadPhoto(UpdateProfilePhotoRequest $request): JsonResponse
    {
        $profile = $this->profiles->uploadPhoto(
            $request->user(),
            $request->file('photo'),
        );

        return $this->success(new ProfileResource($profile->load('user')), 'Profile photo updated successfully');
    }

    public function photo(Request $request): BinaryFileResponse|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $profile = $this->profiles->get($user);
        $path = $profile->avatar_path;

        if ($path === null || ! Storage::disk('local')->exists($path)) {
            return response()->json([
                'success' => false,
                'message' => 'Profile photo not found',
                'data' => null,
                'meta' => [],
            ], 404);
        }

        return response()->file(Storage::disk('local')->path($path), [
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function removePhoto(Request $request): JsonResponse
    {
        $profile = $this->profiles->removePhoto($request->user());

        return $this->success(new ProfileResource($profile->load('user')), 'Profile photo removed successfully');
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $this->profiles->changePassword(
            $request->user(),
            $request->string('current_password')->toString(),
            $request->string('password')->toString(),
        );

        return $this->success(null, 'Password changed successfully');
    }

    private function success(mixed $data, string $message): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $data,
            'meta' => [],
        ]);
    }
}
