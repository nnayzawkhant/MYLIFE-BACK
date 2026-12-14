<?php

namespace App\Http\Controllers\Api\V1\Dashboard;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Dashboard\DashboardActivitiesRequest;
use App\Http\Requests\Api\V1\Dashboard\DashboardAnalyticsRequest;
use App\Http\Requests\Api\V1\Dashboard\DashboardSummaryRequest;
use App\Http\Requests\Api\V1\Dashboard\DashboardTodayRequest;
use App\Http\Requests\Api\V1\Dashboard\DashboardUpcomingRequest;
use App\Http\Resources\Api\V1\Dashboard\DashboardResource;
use App\Models\User;
use App\Services\Dashboard\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(private readonly DashboardService $dashboard) {}

    public function show(DashboardSummaryRequest $request): JsonResponse
    {
        return $this->success(
            $this->dashboard->dashboard($this->user($request), $request->validated('timezone')),
            'Dashboard retrieved',
        );
    }

    public function summary(DashboardSummaryRequest $request): JsonResponse
    {
        return $this->success(
            $this->dashboard->summary($this->user($request), $request->validated('timezone')),
            'Dashboard summary retrieved',
        );
    }

    public function today(DashboardTodayRequest $request): JsonResponse
    {
        $values = $request->validated();

        return $this->success(
            $this->dashboard->today(
                $this->user($request),
                $values['date'] ?? null,
                $values['timezone'] ?? null,
            ),
            'Today overview retrieved',
        );
    }

    public function upcoming(DashboardUpcomingRequest $request): JsonResponse
    {
        $values = $request->validated();

        return $this->success(
            $this->dashboard->upcoming(
                $this->user($request),
                $values['start_date'] ?? null,
                $values['end_date'] ?? null,
                $values['limit'] ?? 10,
                $values['type'] ?? null,
                $values['timezone'] ?? null,
            ),
            'Upcoming items retrieved',
        );
    }

    public function finance(Request $request): JsonResponse
    {
        return $this->success(
            $this->dashboard->finance($this->user($request)),
            'Finance summary retrieved',
        );
    }

    public function goals(Request $request): JsonResponse
    {
        return $this->success($this->dashboard->goals($this->user($request)), 'Goal summary retrieved');
    }

    public function habits(Request $request): JsonResponse
    {
        return $this->success($this->dashboard->habits($this->user($request)), 'Habit summary retrieved');
    }

    public function activities(DashboardActivitiesRequest $request): JsonResponse
    {
        $values = $request->validated();

        return $this->success(
            $this->dashboard->activities(
                $this->user($request),
                $values['page'] ?? 1,
                $values['per_page'] ?? 15,
            ),
            'Recent activities retrieved',
        );
    }

    public function analytics(DashboardAnalyticsRequest $request): JsonResponse
    {
        $values = $request->validated();

        return $this->success(
            $this->dashboard->analytics(
                $this->user($request),
                $values['period'] ?? 'week',
                $values['start_date'] ?? null,
                $values['end_date'] ?? null,
                $values['timezone'] ?? null,
                $values['currency'] ?? null,
            ),
            'Dashboard analytics retrieved',
        );
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    private function success(array $data, string $message): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => new DashboardResource($data),
            'meta' => [],
        ]);
    }
}
