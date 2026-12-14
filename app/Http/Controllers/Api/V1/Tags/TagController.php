<?php

namespace App\Http\Controllers\Api\V1\Tags;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Tags\AssignTagsRequest;
use App\Http\Requests\Api\V1\Tags\StoreTagRequest;
use App\Http\Requests\Api\V1\Tags\TagIndexRequest;
use App\Http\Requests\Api\V1\Tags\UpdateTagRequest;
use App\Http\Resources\Api\V1\Tags\TagResource;
use App\Models\Tag;
use App\Models\User;
use App\Services\Tags\TagService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TagController extends Controller
{
    public function __construct(private readonly TagService $tags) {}

    public function index(TagIndexRequest $request): JsonResponse
    {
        $user = $this->user($request);
        $tags = $this->tags->listFor($user, $request->validated());
        $data = collect($tags->items())
            ->map(fn (Tag $tag): array => (new TagResource($tag))->resolve($request))
            ->all();

        return $this->success($data, 'Tags retrieved', [
            'pagination' => [
                'current_page' => $tags->currentPage(),
                'last_page' => $tags->lastPage(),
                'per_page' => $tags->perPage(),
                'total' => $tags->total(),
            ],
            'summary' => $this->tags->summaryFor($user),
        ]);
    }

    public function store(StoreTagRequest $request): JsonResponse
    {
        $tag = $this->tags->create($this->user($request), $request->validated());

        return $this->success(
            (new TagResource($this->tags->findFor($this->user($request), $tag->uuid)))->resolve($request),
            'Tag created',
            [],
            201,
        );
    }

    public function show(Request $request, string $uuid): JsonResponse
    {
        return $this->success(
            (new TagResource($this->tags->findFor($this->user($request), $uuid)))->resolve($request),
            'Tag retrieved',
        );
    }

    public function update(UpdateTagRequest $request, string $uuid): JsonResponse
    {
        $tag = $this->tags->update($this->user($request), $uuid, $request->validated());

        return $this->success(
            (new TagResource($tag))->resolve($request),
            'Tag updated',
        );
    }

    public function destroy(Request $request, string $uuid): JsonResponse
    {
        $this->tags->delete($this->user($request), $uuid);

        return $this->success(['deleted' => true], 'Tag deleted');
    }

    public function assignments(Request $request, string $recordType, string $recordUuid): JsonResponse
    {
        $tags = $this->tags->assignedTo($this->user($request), $recordType, $recordUuid);

        return $this->success(
            collect($tags)->map(fn (Tag $tag): array => (new TagResource($tag))->resolve($request))->all(),
            'Assigned tags retrieved',
        );
    }

    public function assign(
        AssignTagsRequest $request,
        string $recordType,
        string $recordUuid,
    ): JsonResponse {
        $tags = $this->tags->assignTo(
            $this->user($request),
            $recordType,
            $recordUuid,
            $request->validated('tag_uuids'),
        );

        return $this->success(
            collect($tags)->map(fn (Tag $tag): array => (new TagResource($tag))->resolve($request))->all(),
            'Tags assigned',
        );
    }

    public function removeAssignment(
        Request $request,
        string $recordType,
        string $recordUuid,
        string $tagUuid,
    ): JsonResponse {
        $removed = $this->tags->removeFrom(
            $this->user($request),
            $recordType,
            $recordUuid,
            $tagUuid,
        );

        return $this->success(['removed' => $removed], 'Tag assignment removed');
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
