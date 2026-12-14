<?php

namespace App\Http\Controllers\Api\V1\Finance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Finance\WalletRequest;
use App\Http\Resources\Api\V1\Finance\WalletResource;
use App\Models\User;
use App\Services\Finance\PersonalFinanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WalletController extends Controller
{
    public function __construct(private readonly PersonalFinanceService $finance) {}

    public function index(Request $request): JsonResponse
    {
        return $this->success(
            WalletResource::collection($this->finance->wallets($this->user($request)))->resolve($request),
            'Wallets retrieved',
        );
    }

    public function store(WalletRequest $request): JsonResponse
    {
        $wallet = $this->finance->createWallet($this->user($request), $request->validated());

        return $this->success((new WalletResource($wallet))->resolve($request), 'Wallet created', 201);
    }

    public function update(WalletRequest $request, string $uuid): JsonResponse
    {
        $wallet = $this->finance->updateWallet($this->user($request), $uuid, $request->validated());

        return $this->success((new WalletResource($wallet))->resolve($request), 'Wallet updated');
    }

    public function destroy(Request $request, string $uuid): JsonResponse
    {
        $this->finance->deleteWallet($this->user($request), $uuid);

        return $this->success(['deleted' => true], 'Wallet deleted');
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    private function success(mixed $data, string $message, int $status = 200): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $data,
            'meta' => [],
        ], $status);
    }
}
