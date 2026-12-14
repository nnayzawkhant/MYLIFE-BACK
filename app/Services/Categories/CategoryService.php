<?php

namespace App\Services\Categories;

use App\Models\Category;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class CategoryService
{
    public const TYPES = [
        'general',
        'tasks',
        'notes',
        'income',
        'expenses',
        'goals',
        'habits',
        'documents',
        'contacts',
    ];

    public const ICONS = [
        'folder',
        'work',
        'finance',
        'health',
        'savings',
        'transport',
        'food',
        'home',
        'school',
        'shopping',
        'travel',
        'star',
        'favorite',
        'fitness',
        'book',
        'calendar',
        'event',
        'tasks',
        'other',
    ];

    public function listFor(User $user, array $filters): LengthAwarePaginator
    {
        $query = $user->categories()->with('parent');

        if (isset($filters['type'])) {
            $query->where('type', $filters['type']);
        }
        if (isset($filters['search'])) {
            $query->where('name', 'like', '%'.trim($filters['search']).'%');
        }
        if (isset($filters['status'])) {
            $query->where('is_active', $filters['status'] === 'active');
        }
        if (isset($filters['parent_id'])) {
            $parent = $user->categories()->where('uuid', $filters['parent_id'])->first();
            if ($parent === null) {
                abort(404);
            }
            $query->where('parent_id', $parent->id);
        }
        if (filter_var($filters['include_children'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $query->with('children');
        }

        $sortBy = $filters['sort_by'] ?? 'sort_order';
        $direction = $filters['sort_direction'] ?? 'asc';

        return $query
            ->orderBy($sortBy, $direction)
            ->orderBy('name')
            ->paginate($filters['per_page'] ?? 20);
    }

    public function summaryFor(User $user): array
    {
        $categories = $user->categories();

        return [
            'total' => (clone $categories)->count(),
            'active' => (clone $categories)->where('is_active', true)->count(),
        ];
    }

    public function findFor(User $user, string $uuid): Category
    {
        return $user->categories()
            ->with(['parent', 'children'])
            ->where('uuid', $uuid)
            ->firstOrFail();
    }

    public function create(User $user, array $attributes): Category
    {
        return DB::transaction(function () use ($user, $attributes): Category {
            $name = $this->normalizeDisplayName($attributes['name']);
            $this->assertUniqueName($user, $attributes['type'], $name);
            $parent = $this->resolveParent(
                $user,
                $attributes['parent_id'] ?? null,
                $attributes['type'],
            );

            return $user->categories()->create([
                'name' => $name,
                'normalized_name' => $this->normalizeName($name),
                'description' => $attributes['description'] ?? null,
                'type' => $attributes['type'],
                'icon' => $attributes['icon'] ?? null,
                'color' => $attributes['color'] ?? null,
                'parent_id' => $parent?->id,
                'is_active' => $attributes['is_active'] ?? true,
                'sort_order' => $attributes['sort_order'] ?? 0,
                'is_system' => false,
            ]);
        });
    }

    public function update(User $user, string $uuid, array $attributes): Category
    {
        return DB::transaction(function () use ($user, $uuid, $attributes): Category {
            $category = $this->findFor($user, $uuid);
            $this->assertModifiable($category);

            if (array_key_exists('name', $attributes)) {
                $name = $this->normalizeDisplayName($attributes['name']);
                $this->assertUniqueName($user, $category->type, $name, $category->id);
                $attributes['name'] = $name;
                $attributes['normalized_name'] = $this->normalizeName($name);
            }

            if (array_key_exists('parent_id', $attributes)) {
                $parent = $this->resolveParent(
                    $user,
                    $attributes['parent_id'],
                    $category->type,
                    $category,
                );
                $attributes['parent_id'] = $parent?->id;
            }

            if (array_key_exists('is_active', $attributes)
                && ! filter_var($attributes['is_active'], FILTER_VALIDATE_BOOLEAN)) {
                $this->assertNoActiveChildren($category);
            }

            $category->fill($attributes)->save();

            return $category->fresh(['parent', 'children']);
        });
    }

    public function setStatus(User $user, string $uuid, bool $isActive): Category
    {
        return DB::transaction(function () use ($user, $uuid, $isActive): Category {
            $category = $this->findFor($user, $uuid);
            $this->assertModifiable($category);
            if ($isActive && $category->parent !== null && ! $category->parent->is_active) {
                throw ValidationException::withMessages([
                    'is_active' => ['An active category cannot have an inactive parent.'],
                ]);
            }
            if (! $isActive) {
                $this->assertNoActiveChildren($category);
            }
            $category->forceFill(['is_active' => $isActive])->save();

            return $category->fresh(['parent', 'children']);
        });
    }

    public function delete(User $user, string $uuid): void
    {
        DB::transaction(function () use ($user, $uuid): void {
            $category = $this->findFor($user, $uuid);
            $this->assertModifiable($category);
            if ($category->children()->exists()) {
                throw ValidationException::withMessages([
                    'category' => ['Move or remove child categories before deleting this category.'],
                ]);
            }
            $category->delete();
        });
    }

    public function reorder(User $user, string $type, array $items): void
    {
        DB::transaction(function () use ($user, $type, $items): void {
            $uuids = array_column($items, 'uuid');
            $categories = $user->categories()
                ->where('type', $type)
                ->whereIn('uuid', $uuids)
                ->lockForUpdate()
                ->get()
                ->keyBy('uuid');

            if ($categories->count() !== count($items)) {
                abort(404);
            }

            foreach ($items as $item) {
                $category = $categories->get($item['uuid']);
                $this->assertModifiable($category);
                $category->forceFill(['sort_order' => $item['sort_order']])->save();
            }
        });
    }

    private function resolveParent(
        User $user,
        ?string $parentUuid,
        string $type,
        ?Category $category = null,
    ): ?Category {
        if ($parentUuid === null || $parentUuid === '') {
            return null;
        }

        $parent = $user->categories()
            ->where('uuid', $parentUuid)
            ->where('type', $type)
            ->where('is_active', true)
            ->first();

        if ($parent === null) {
            throw ValidationException::withMessages([
                'parent_id' => ['Select an active parent category owned by this account and with the same type.'],
            ]);
        }

        for ($ancestor = $parent; $ancestor !== null; $ancestor = $ancestor->parent) {
            if ($category !== null && $ancestor->is($category)) {
                throw ValidationException::withMessages([
                    'parent_id' => ['A category cannot be its own parent or a descendant of itself.'],
                ]);
            }
        }

        return $parent;
    }

    private function assertUniqueName(
        User $user,
        string $type,
        string $name,
        ?int $ignoreId = null,
    ): void {
        $query = $user->categories()
            ->where('type', $type)
            ->where('normalized_name', $this->normalizeName($name));
        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }
        if ($query->exists()) {
            throw ValidationException::withMessages([
                'name' => ['A category with this name already exists in this type.'],
            ]);
        }
    }

    private function assertNoActiveChildren(Category $category): void
    {
        if ($category->children()->where('is_active', true)->exists()) {
            throw ValidationException::withMessages([
                'is_active' => ['Deactivate or move active child categories first.'],
            ]);
        }
    }

    private function assertModifiable(Category $category): void
    {
        if ($category->is_system) {
            throw new AccessDeniedHttpException('System categories cannot be changed.');
        }
    }

    private function normalizeDisplayName(string $name): string
    {
        return preg_replace('/\s+/u', ' ', trim($name)) ?? trim($name);
    }

    private function normalizeName(string $name): string
    {
        return mb_strtolower($this->normalizeDisplayName($name), 'UTF-8');
    }
}
