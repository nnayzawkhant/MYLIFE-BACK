<?php

namespace App\Http\Controllers\Api\V1\Calendar;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Calendar\CalendarQueryRequest;
use App\Models\User;
use App\Services\Calendar\CalendarService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CalendarController extends Controller
{
    public function __construct(private readonly CalendarService $calendar) {}

    public function overview(CalendarQueryRequest $request): JsonResponse
    {
        return $this->success(
            $this->calendar->overview($this->user($request), $request->validated()),
            'Calendar overview retrieved',
        );
    }

    public function day(CalendarQueryRequest $request): JsonResponse
    {
        return $this->success(
            $this->calendar->day($this->user($request), $request->validated()),
            'Calendar day retrieved',
        );
    }

    public function week(CalendarQueryRequest $request): JsonResponse
    {
        return $this->success(
            $this->calendar->week($this->user($request), $request->validated()),
            'Calendar week retrieved',
        );
    }

    public function month(CalendarQueryRequest $request): JsonResponse
    {
        return $this->success(
            $this->calendar->month($this->user($request), $request->validated()),
            'Calendar month retrieved',
        );
    }

    public function agenda(CalendarQueryRequest $request): JsonResponse
    {
        $data = $this->calendar->agenda($this->user($request), $request->validated());
        $meta = ['pagination' => $data['pagination']];
        unset($data['pagination']);

        return $this->success($data, 'Calendar agenda retrieved', $meta);
    }

    public function summary(CalendarQueryRequest $request): JsonResponse
    {
        return $this->success(
            $this->calendar->summary($this->user($request), $request->validated()),
            'Calendar summary retrieved',
        );
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    private function success(
        mixed $data,
        string $message,
        array $meta = [],
    ): JsonResponse {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $data,
            'meta' => $meta,
        ]);
    }
}
