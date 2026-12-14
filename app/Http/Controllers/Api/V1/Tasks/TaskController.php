<?php

namespace App\Http\Controllers\Api\V1\Tasks;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Tasks\CompleteTaskRequest;
use App\Http\Requests\Api\V1\Tasks\StoreSubtaskRequest;
use App\Http\Requests\Api\V1\Tasks\StoreTaskRequest;
use App\Http\Requests\Api\V1\Tasks\TaskIndexRequest;
use App\Http\Requests\Api\V1\Tasks\TaskPinRequest;
use App\Http\Requests\Api\V1\Tasks\TaskReorderRequest;
use App\Http\Requests\Api\V1\Tasks\TaskStatusRequest;
use App\Http\Requests\Api\V1\Tasks\UpdateSubtaskRequest;
use App\Http\Requests\Api\V1\Tasks\UpdateTaskRequest;
use App\Http\Resources\Api\V1\Tasks\TaskResource;
use App\Models\User;
use App\Services\Tasks\TaskService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TaskController extends Controller
{
    public function __construct(private readonly TaskService $tasks) {}

    public function index(TaskIndexRequest $request): JsonResponse
    {
        $paginator = $this->tasks->listFor($this->user($request), $request->validated());
        $data = TaskResource::collection($paginator->items())->resolve($request);

        return $this->success($data, 'Tasks retrieved', [
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function summary(Request $request): JsonResponse
    {
        return $this->success($this->tasks->summary($this->user($request)), 'Task summary retrieved');
    }

    public function store(StoreTaskRequest $request): JsonResponse
    {
        $task = $this->tasks->create($this->user($request), $request->validated());

        return $this->success(
            (new TaskResource($task))->resolve($request),
            'Task created',
            [],
            201,
        );
    }

    public function show(Request $request, string $uuid): JsonResponse
    {
        return $this->success(
            (new TaskResource($this->tasks->findFor($this->user($request), $uuid)))->resolve($request),
            'Task retrieved',
        );
    }

    public function update(UpdateTaskRequest $request, string $uuid): JsonResponse
    {
        $task = $this->tasks->update($this->user($request), $uuid, $request->validated());

        return $this->success((new TaskResource($task))->resolve($request), 'Task updated');
    }

    public function destroy(Request $request, string $uuid): JsonResponse
    {
        $this->tasks->delete($this->user($request), $uuid);

        return $this->success(['deleted' => true], 'Task deleted');
    }

    public function status(TaskStatusRequest $request, string $uuid): JsonResponse
    {
        $task = $this->tasks->setStatus(
            $this->user($request),
            $uuid,
            $request->validated('status'),
        );

        return $this->success((new TaskResource($task))->resolve($request), 'Task status updated');
    }

    public function complete(CompleteTaskRequest $request, string $uuid): JsonResponse
    {
        $task = $this->tasks->complete(
            $this->user($request),
            $uuid,
            $request->validated('actual_minutes'),
        );

        return $this->success((new TaskResource($task))->resolve($request), 'Task completed');
    }

    public function reopen(Request $request, string $uuid): JsonResponse
    {
        $task = $this->tasks->reopen($this->user($request), $uuid);

        return $this->success((new TaskResource($task))->resolve($request), 'Task reopened');
    }

    public function pin(TaskPinRequest $request, string $uuid): JsonResponse
    {
        $task = $this->tasks->setPinned(
            $this->user($request),
            $uuid,
            $request->boolean('is_pinned'),
        );

        return $this->success((new TaskResource($task))->resolve($request), 'Task pin updated');
    }

    public function subtasks(Request $request, string $uuid): JsonResponse
    {
        $subtasks = $this->tasks->subtasks($this->user($request), $uuid);

        return $this->success(
            TaskResource::collection($subtasks)->resolve($request),
            'Subtasks retrieved',
        );
    }

    public function storeSubtask(StoreSubtaskRequest $request, string $uuid): JsonResponse
    {
        $task = $this->tasks->createSubtask($this->user($request), $uuid, $request->validated());

        return $this->success(
            (new TaskResource($task))->resolve($request),
            'Subtask created',
            [],
            201,
        );
    }

    public function updateSubtask(
        UpdateSubtaskRequest $request,
        string $uuid,
        string $subtaskUuid,
    ): JsonResponse {
        $task = $this->tasks->updateSubtask(
            $this->user($request),
            $uuid,
            $subtaskUuid,
            $request->validated(),
        );

        return $this->success((new TaskResource($task))->resolve($request), 'Subtask updated');
    }

    public function destroySubtask(Request $request, string $uuid, string $subtaskUuid): JsonResponse
    {
        $this->tasks->deleteSubtask($this->user($request), $uuid, $subtaskUuid);

        return $this->success(['deleted' => true], 'Subtask deleted');
    }

    public function reorder(TaskReorderRequest $request): JsonResponse
    {
        $this->tasks->reorder(
            $this->user($request),
            $request->validated('parent_task_id'),
            $request->validated('items'),
        );

        return $this->success(['reordered' => true], 'Tasks reordered');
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
