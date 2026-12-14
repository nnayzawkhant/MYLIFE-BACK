<?php

namespace App\Http\Controllers\Api\V1\Categories;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Categories\CategoryIndexRequest;
use App\Http\Requests\Api\V1\Categories\CategoryStatusRequest;
use App\Http\Requests\Api\V1\Categories\ReorderCategoriesRequest;
use App\Http\Requests\Api\V1\Categories\StoreCategoryRequest;
use App\Http\Requests\Api\V1\Categories\UpdateCategoryRequest;
use App\Http\Resources\Api\V1\Categories\CategoryResource;
use App\Models\Category;
use App\Models\User;
use App\Services\Categories\CategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    public function __construct(private readonly CategoryService $categories) {}

    public function index(CategoryIndexRequest $request): JsonResponse
    {
        $user = $this->user($request);
        $categories = $this->categories->listFor($user, $request->validated());
        $data = collect($categories->items())
            ->map(fn (Category $category): array => (new CategoryResource($category))->resolve($request))
            ->all();

        return $this->success($data, 'Categories retrieved', [
            'pagination' => [
                'current_page' => $categories->currentPage(),
                'last_page' => $categories->lastPage(),
                'per_page' => $categories->perPage(),
                'total' => $categories->total(),
            ],
            'summary' => $this->categories->summaryFor($user),
        ]);
    }

    public function store(StoreCategoryRequest $request): JsonResponse
    {
        $category = $this->categories->create($this->user($request), $request->validated());

        return $this->success(
            (new CategoryResource($category->load(['parent', 'children'])))->resolve($request),
            'Category created',
            [],
            201,
        );
    }

    public function show(Request $request, string $uuid): JsonResponse
    {
        $category = $this->categories->findFor($this->user($request), $uuid);

        return $this->success(
            (new CategoryResource($category))->resolve($request),
            'Category retrieved',
        );
    }

    public function update(UpdateCategoryRequest $request, string $uuid): JsonResponse
    {
        $category = $this->categories->update(
            $this->user($request),
            $uuid,
            $request->validated(),
        );

        return $this->success(
            (new CategoryResource($category))->resolve($request),
            'Category updated',
        );
    }

    public function destroy(Request $request, string $uuid): JsonResponse
    {
        $this->categories->delete($this->user($request), $uuid);

        return $this->success(['deleted' => true], 'Category deleted');
    }

    public function status(CategoryStatusRequest $request, string $uuid): JsonResponse
    {
        $category = $this->categories->setStatus(
            $this->user($request),
            $uuid,
            $request->boolean('is_active'),
        );

        return $this->success(
            (new CategoryResource($category))->resolve($request),
            'Category status updated',
        );
    }

    public function reorder(ReorderCategoriesRequest $request): JsonResponse
    {
        $this->categories->reorder(
            $this->user($request),
            $request->string('type')->toString(),
            $request->validated('items'),
        );

        return $this->success(['reordered' => true], 'Categories reordered');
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
