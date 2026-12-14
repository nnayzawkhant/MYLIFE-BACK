<?php

namespace App\Services\Tags;

use App\Models\Tag;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TagService
{
    public function listFor(User $user, array $filters): LengthAwarePaginator
    {
        $query = $this->withUsageCount($user->tags());
        if (isset($filters['search'])) {
            $query->where('name', 'like', '%'.trim($filters['search']).'%');
        }

        return $query
            ->orderBy($filters['sort_by'] ?? 'name', $filters['sort_direction'] ?? 'asc')
            ->paginate($filters['per_page'] ?? 20);
    }

    public function summaryFor(User $user): array
    {
        return ['total' => $user->tags()->count()];
    }

    public function findFor(User $user, string $uuid): Tag
    {
        return $this->withUsageCount($user->tags())
            ->where('uuid', $uuid)
            ->firstOrFail();
    }

    public function create(User $user, array $attributes): Tag
    {
        $name = $this->normalizeDisplayName($attributes['name']);
        $this->assertUniqueName($user, $name);

        return $user->tags()->create([
            'name' => $name,
            'normalized_name' => $this->normalizeName($name),
            'color' => $attributes['color'] ?? null,
        ]);
    }

    public function update(User $user, string $uuid, array $attributes): Tag
    {
        $tag = $this->findFor($user, $uuid);
        if (array_key_exists('name', $attributes)) {
            $name = $this->normalizeDisplayName($attributes['name']);
            $this->assertUniqueName($user, $name, $tag->id);
            $attributes['name'] = $name;
            $attributes['normalized_name'] = $this->normalizeName($name);
        }
        $tag->fill($attributes)->save();

        return $this->findFor($user, $uuid);
    }

    public function delete(User $user, string $uuid): void
    {
        DB::transaction(function () use ($user, $uuid): void {
            $this->findFor($user, $uuid)->delete();
        });
    }

    public function assignedTo(User $user, string $recordType, string $recordUuid): array
    {
        $recordId = $this->recordId($user, $recordType, $recordUuid);

        return $this->withUsageCount($user->tags())
            ->whereIn('id', DB::table('taggables')
                ->select('tag_id')
                ->where('user_id', $user->id)
                ->where('taggable_type', $recordType)
                ->where('taggable_id', $recordId))
            ->orderBy('name')
            ->get()
            ->all();
    }

    public function assignTo(
        User $user,
        string $recordType,
        string $recordUuid,
        array $tagUuids,
    ): array {
        $recordId = $this->recordId($user, $recordType, $recordUuid);
        $tags = $user->tags()->whereIn('uuid', $tagUuids)->get(['id', 'uuid']);
        if ($tags->count() !== count($tagUuids)) {
            throw ValidationException::withMessages([
                'tag_uuids' => ['One or more selected tags are not available to this account.'],
            ]);
        }

        DB::transaction(function () use ($user, $recordType, $recordId, $tags): void {
            DB::table('taggables')
                ->where('user_id', $user->id)
                ->where('taggable_type', $recordType)
                ->where('taggable_id', $recordId)
                ->delete();

            if ($tags->isNotEmpty()) {
                $now = now();
                DB::table('taggables')->insert(
                    $tags->map(fn (Tag $tag): array => [
                        'tag_id' => $tag->id,
                        'user_id' => $user->id,
                        'taggable_type' => $recordType,
                        'taggable_id' => $recordId,
                        'created_at' => $now,
                    ])->all(),
                );
            }
        });

        return $this->assignedTo($user, $recordType, $recordUuid);
    }

    public function removeFrom(
        User $user,
        string $recordType,
        string $recordUuid,
        string $tagUuid,
    ): bool {
        $recordId = $this->recordId($user, $recordType, $recordUuid);
        $tag = $user->tags()->where('uuid', $tagUuid)->firstOrFail();

        return DB::table('taggables')
            ->where('user_id', $user->id)
            ->where('tag_id', $tag->id)
            ->where('taggable_type', $recordType)
            ->where('taggable_id', $recordId)
            ->delete() > 0;
    }

    private function withUsageCount($query)
    {
        return $query->addSelect([
            'usage_count' => DB::table('taggables')
                ->selectRaw('COUNT(*)')
                ->whereColumn('taggables.tag_id', 'tags.id')
                ->whereColumn('taggables.user_id', 'tags.user_id'),
        ]);
    }

    private function assertUniqueName(User $user, string $name, ?int $ignoreId = null): void
    {
        $query = $user->tags()->where('normalized_name', $this->normalizeName($name));
        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }
        if ($query->exists()) {
            throw ValidationException::withMessages([
                'name' => ['A tag with this name already exists.'],
            ]);
        }
    }

    private function recordId(User $user, string $recordType, string $recordUuid): int
    {
        $table = match ($recordType) {
            'task' => 'tasks',
            'event' => 'events',
            'memory' => 'memories',
            'transaction' => 'transactions',
            default => null,
        };
        if ($table === null) {
            throw ValidationException::withMessages([
                'record_type' => ['Tag assignments are not supported for this record type.'],
            ]);
        }

        $recordId = DB::table($table)
            ->where('user_id', $user->id)
            ->where('uuid', $recordUuid)
            ->whereNull('deleted_at')
            ->value('id');
        if ($recordId === null) {
            abort(404);
        }

        return (int) $recordId;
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
