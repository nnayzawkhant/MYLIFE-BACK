<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdatePreferencesRequest;
use App\Models\UserPreference;
use Illuminate\Http\JsonResponse;

class PreferenceController extends Controller
{
    public function show(): JsonResponse
    {
        $preference = $this->preference();

        return $this->success($this->resource($preference), 'Preferences loaded');
    }

    public function update(UpdatePreferencesRequest $request): JsonResponse
    {
        $preference = $this->preference();
        $preference->update($request->validated());

        return $this->success($this->resource($preference->fresh()), 'Preferences updated');
    }

    private function preference(): UserPreference
    {
        return UserPreference::firstOrCreate(
            ['user_id' => auth()->id()],
            [
                'language' => 'my',
                'theme' => 'light',
                'currency' => 'MMK',
                'timezone' => 'Asia/Yangon',
                'date_format' => 'yyyy-MM-dd',
                'notification_enabled' => true,
            ],
        );
    }

    private function resource(UserPreference $preference): array
    {
        return [
            'language' => $preference->language,
            'theme' => $preference->theme,
            'currency' => $preference->currency,
            'timezone' => $preference->timezone,
            'date_format' => $preference->date_format,
            'notification_enabled' => $preference->notification_enabled,
            'notification_preferences' => $preference->notification_preferences,
        ];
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
