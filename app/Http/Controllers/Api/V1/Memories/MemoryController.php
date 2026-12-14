<?php

namespace App\Http\Controllers\Api\V1\Memories;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Memories\MemoryIndexRequest;
use App\Http\Requests\Api\V1\Memories\StoreMemoryAttachmentRequest;
use App\Http\Requests\Api\V1\Memories\StoreMemoryRequest;
use App\Http\Requests\Api\V1\Memories\UpdateMemoryRequest;
use App\Http\Resources\Api\V1\Memories\MemoryAttachmentResource;
use App\Http\Resources\Api\V1\Memories\MemoryResource;
use App\Models\User;
use App\Services\Memories\MemoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MemoryController extends Controller
{
    public function __construct(private readonly MemoryService $memories) {}

    public function index(MemoryIndexRequest $request): JsonResponse
    {
        $paginator = $this->memories->listFor($this->user($request), $request->validated());

        return $this->success(
            MemoryResource::collection($paginator->items())->resolve($request),
            'Memories retrieved',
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

    public function store(StoreMemoryRequest $request): JsonResponse
    {
        $memory = $this->memories->create($this->user($request), $request->validated());

        return $this->success((new MemoryResource($memory))->resolve($request), 'Memory saved', [], 201);
    }

    public function show(Request $request, string $uuid): JsonResponse
    {
        $memory = $this->memories->findFor($this->user($request), $uuid);

        return $this->success((new MemoryResource($memory))->resolve($request), 'Memory retrieved');
    }

    public function update(UpdateMemoryRequest $request, string $uuid): JsonResponse
    {
        $memory = $this->memories->update($this->user($request), $uuid, $request->validated());

        return $this->success((new MemoryResource($memory))->resolve($request), 'Memory updated');
    }

    public function destroy(Request $request, string $uuid): JsonResponse
    {
        $this->memories->delete($this->user($request), $uuid);

        return $this->success(['deleted' => true], 'Memory deleted');
    }

    public function storeAttachment(StoreMemoryAttachmentRequest $request, string $uuid): JsonResponse
    {
        $attachment = $this->memories->storeAttachment(
            $this->user($request),
            $uuid,
            $request->validated('client_uuid'),
            $request->file('file'),
            $request->validated('duration_seconds'),
        );

        return $this->success(
            (new MemoryAttachmentResource($attachment))->resolve($request),
            'Attachment uploaded',
            [],
            201,
        );
    }

    public function downloadAttachment(Request $request, string $uuid): StreamedResponse
    {
        $attachment = $this->memories->attachmentFor($this->user($request), $uuid);
        abort_unless(Storage::disk('local')->exists($attachment->storage_path), 404);

        return Storage::disk('local')->download(
            $attachment->storage_path,
            $attachment->original_name,
            ['Content-Type' => $attachment->mime_type],
        );
    }

    public function destroyAttachment(Request $request, string $uuid, string $attachmentUuid): JsonResponse
    {
        $this->memories->deleteAttachment($this->user($request), $uuid, $attachmentUuid);

        return $this->success(['deleted' => true], 'Attachment deleted');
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
