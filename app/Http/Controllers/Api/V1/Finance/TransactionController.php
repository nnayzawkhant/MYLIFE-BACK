<?php

namespace App\Http\Controllers\Api\V1\Finance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Finance\StoreTransactionRequest;
use App\Http\Requests\Api\V1\Finance\TransactionIndexRequest;
use App\Http\Requests\Api\V1\Finance\UpdateTransactionRequest;
use App\Http\Requests\Api\V1\Memories\StoreMemoryAttachmentRequest;
use App\Http\Resources\Api\V1\Finance\TransactionResource;
use App\Http\Resources\Api\V1\Memories\MemoryAttachmentResource;
use App\Models\User;
use App\Services\Finance\PersonalFinanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TransactionController extends Controller
{
    public function __construct(private readonly PersonalFinanceService $finance) {}

    public function index(TransactionIndexRequest $request): JsonResponse
    {
        $paginator = $this->finance->listTransactions($this->user($request), $request->validated());

        return $this->success(
            TransactionResource::collection($paginator->items())->resolve($request),
            'Transactions retrieved',
            [
                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                ],
            ],
        );
    }

    public function summary(Request $request): JsonResponse
    {
        return $this->success($this->finance->summary($this->user($request)), 'Finance summary retrieved');
    }

    public function store(StoreTransactionRequest $request): JsonResponse
    {
        $transaction = $this->finance->createTransaction($this->user($request), $request->validated());

        return $this->success(
            (new TransactionResource($transaction))->resolve($request),
            'Transaction created',
            [],
            201,
        );
    }

    public function show(Request $request, string $uuid): JsonResponse
    {
        return $this->success(
            (new TransactionResource($this->finance->findTransaction($this->user($request), $uuid)))
                ->resolve($request),
            'Transaction retrieved',
        );
    }

    public function update(UpdateTransactionRequest $request, string $uuid): JsonResponse
    {
        $transaction = $this->finance->updateTransaction(
            $this->user($request),
            $uuid,
            $request->validated(),
        );

        return $this->success((new TransactionResource($transaction))->resolve($request), 'Transaction updated');
    }

    public function destroy(Request $request, string $uuid): JsonResponse
    {
        $this->finance->deleteTransaction($this->user($request), $uuid);

        return $this->success(['deleted' => true], 'Transaction deleted');
    }

    public function storeReceipt(StoreMemoryAttachmentRequest $request, string $uuid): JsonResponse
    {
        $attachment = $this->finance->storeReceipt(
            $this->user($request),
            $uuid,
            $request->validated('client_uuid'),
            $request->file('file'),
        );

        return $this->success(
            (new MemoryAttachmentResource($attachment))->resolve($request),
            'Receipt uploaded',
            [],
            201,
        );
    }

    public function destroyReceipt(Request $request, string $uuid, string $attachmentUuid): JsonResponse
    {
        $this->finance->deleteReceipt($this->user($request), $uuid, $attachmentUuid);

        return $this->success(['deleted' => true], 'Receipt deleted');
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
        int $status = 200,
    ): JsonResponse {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $data,
            'meta' => $meta,
        ], $status);
    }
}
