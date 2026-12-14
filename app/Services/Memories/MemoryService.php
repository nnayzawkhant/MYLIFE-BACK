<?php

namespace App\Services\Memories;

use App\Models\Category;
use App\Models\Memory;
use App\Models\MemoryAttachment;
use App\Models\User;
use App\Services\Tags\TagService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MemoryService
{
    public function __construct(
        private readonly TagService $tags,
        private readonly MemoryAttachmentService $attachments,
    ) {}

    public function listFor(User $user, array $filters): LengthAwarePaginator
    {
        $query = $this->baseQuery($user);
        $query->where('is_archived', filter_var($filters['archived'] ?? false, FILTER_VALIDATE_BOOLEAN));
        if (isset($filters['type'])) {
            $query->where('memory_type', $filters['type']);
        }
        if (isset($filters['favorite'])) {
            $query->where('is_favorite', filter_var($filters['favorite'], FILTER_VALIDATE_BOOLEAN));
        }
        if (isset($filters['search'])) {
            $search = trim($filters['search']);
            $query->where(fn (Builder $builder): Builder => $builder
                ->where('title', 'like', '%'.$search.'%')
                ->orWhere('description', 'like', '%'.$search.'%')
                ->orWhereHas('attachments', fn (Builder $attachments): Builder => $attachments
                    ->where('original_name', 'like', '%'.$search.'%')));
        }
        if (isset($filters['category_uuid'])) {
            $query->whereHas('category', fn (Builder $category): Builder => $category
                ->where('uuid', $filters['category_uuid'])
                ->where('user_id', $user->id));
        }
        if (isset($filters['tag_uuid'])) {
            $query->whereExists(fn ($tags): mixed => $tags
                ->selectRaw('1')
                ->from('taggables')
                ->join('tags', 'tags.id', '=', 'taggables.tag_id')
                ->whereColumn('taggables.taggable_id', 'memories.id')
                ->where('taggables.taggable_type', 'memory')
                ->where('taggables.user_id', $user->id)
                ->where('tags.user_id', $user->id)
                ->where('tags.uuid', $filters['tag_uuid']));
        }
        $timezone = $this->timezone($user);
        if (isset($filters['from_date'])) {
            $query->where('memory_date', '>=', $this->localDate($filters['from_date'], $timezone)->utc());
        }
        if (isset($filters['to_date'])) {
            $query->where('memory_date', '<', $this->localDate($filters['to_date'], $timezone)->addDay()->utc());
        }

        return $query
            ->orderBy($filters['sort_by'] ?? 'updated_at', $filters['sort_direction'] ?? 'desc')
            ->paginate($filters['per_page'] ?? 20);
    }

    public function findFor(User $user, string $uuid): Memory
    {
        return $this->baseQuery($user)->where('uuid', $uuid)->firstOrFail();
    }

    public function create(User $user, array $attributes): Memory
    {
        return DB::transaction(function () use ($user, $attributes): Memory {
            $existing = Memory::query()
                ->where('user_id', $user->id)
                ->where('client_uuid', $attributes['client_uuid'])
                ->first();
            if ($existing !== null) {
                return $this->findFor($user, $existing->uuid);
            }
            $categoryId = $this->resolveCategory($user, $attributes['category_uuid'] ?? null);
            $memory = Memory::query()->create([
                'client_uuid' => $attributes['client_uuid'],
                'user_id' => $user->id,
                'category_id' => $categoryId,
                'title' => trim($attributes['title']),
                'description' => $this->nullableTrim($attributes['description'] ?? null),
                'memory_type' => $attributes['memory_type'],
                'memory_date' => $this->toUtc($attributes['memory_date'] ?? null, $user),
                'is_favorite' => $attributes['is_favorite'] ?? false,
                'is_archived' => $attributes['is_archived'] ?? false,
            ]);
            if (array_key_exists('tag_uuids', $attributes)) {
                $this->tags->assignTo($user, 'memory', $memory->uuid, $attributes['tag_uuids']);
            }

            return $this->findFor($user, $memory->uuid);
        });
    }

    public function update(User $user, string $uuid, array $attributes): Memory
    {
        return DB::transaction(function () use ($user, $uuid, $attributes): Memory {
            $memory = Memory::query()
                ->where('user_id', $user->id)
                ->where('uuid', $uuid)
                ->lockForUpdate()
                ->firstOrFail();
            $this->assertNoConflict($memory, $attributes['expected_updated_at'] ?? null);
            unset($attributes['expected_updated_at']);
            if (array_key_exists('category_uuid', $attributes)) {
                $attributes['category_id'] = $this->resolveCategory($user, $attributes['category_uuid']);
            }
            unset($attributes['category_uuid']);
            if (array_key_exists('memory_date', $attributes)) {
                $attributes['memory_date'] = $this->toUtc($attributes['memory_date'], $user);
            }
            if (isset($attributes['title'])) {
                $attributes['title'] = trim($attributes['title']);
            }
            if (array_key_exists('description', $attributes)) {
                $attributes['description'] = $this->nullableTrim($attributes['description']);
            }
            $tagUuids = $attributes['tag_uuids'] ?? null;
            unset($attributes['tag_uuids']);
            $memory->fill($attributes)->save();
            if ($tagUuids !== null) {
                $this->tags->assignTo($user, 'memory', $memory->uuid, $tagUuids);
            }

            return $this->findFor($user, $uuid);
        });
    }

    public function delete(User $user, string $uuid): void
    {
        DB::transaction(function () use ($user, $uuid): void {
            $memory = Memory::query()
                ->where('user_id', $user->id)
                ->where('uuid', $uuid)
                ->lockForUpdate()
                ->firstOrFail();
            DB::table('taggables')
                ->where('user_id', $user->id)
                ->where('taggable_type', 'memory')
                ->where('taggable_id', $memory->id)
                ->delete();
            $memory->attachments()->get()->each(function (MemoryAttachment $attachment): void {
                $this->attachments->deleteFile($attachment);
                $attachment->delete();
            });
            $memory->delete();
        });
    }

    public function storeAttachment(
        User $user,
        string $memoryUuid,
        string $clientUuid,
        UploadedFile $file,
        ?int $durationSeconds = null,
    ): MemoryAttachment {
        $memory = $this->findFor($user, $memoryUuid);

        return $this->attachments->storeForMemory($user, $memory, $clientUuid, $file, $durationSeconds);
    }

    public function attachmentFor(User $user, string $uuid): MemoryAttachment
    {
        return $this->attachments->forUser($user, $uuid);
    }

    public function deleteAttachment(User $user, string $memoryUuid, string $attachmentUuid): void
    {
        $memory = $this->findFor($user, $memoryUuid);
        $attachment = $memory->attachments()
            ->where('uuid', $attachmentUuid)
            ->firstOrFail();
        $this->attachments->deleteFile($attachment);
        $attachment->delete();
    }

    private function baseQuery(User $user): Builder
    {
        return Memory::query()
            ->where('user_id', $user->id)
            ->with([
                'category',
                'attachments',
                'tags' => fn (MorphToMany $tags): MorphToMany => $tags->wherePivot('user_id', $user->id),
            ]);
    }

    private function resolveCategory(User $user, ?string $uuid): ?int
    {
        if ($uuid === null || $uuid === '') {
            return null;
        }
        $category = Category::query()
            ->where('user_id', $user->id)
            ->where('uuid', $uuid)
            ->where('type', 'notes')
            ->where('is_active', true)
            ->first();
        if ($category === null) {
            throw ValidationException::withMessages([
                'category_uuid' => ['Select an active memory category owned by this account.'],
            ]);
        }

        return $category->id;
    }

    private function assertNoConflict(Memory $memory, ?string $expectedUpdatedAt): void
    {
        if ($expectedUpdatedAt === null) {
            return;
        }
        $expected = CarbonImmutable::parse($expectedUpdatedAt)->utc();
        if (! $memory->updated_at?->utc()->equalTo($expected)) {
            abort(409, 'This memory changed on the server. Refresh it before applying this update.');
        }
    }

    private function timezone(User $user): string
    {
        $user->loadMissing(['preferences', 'profile']);

        return $user->preferences?->timezone ?? $user->profile?->timezone ?? 'Asia/Yangon';
    }

    private function toUtc(?string $value, User $user): ?CarbonImmutable
    {
        return $value === null ? null : CarbonImmutable::parse($value, $this->timezone($user))->utc();
    }

    private function localDate(string $date, string $timezone): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $date, $timezone);
    }

    private function nullableTrim(?string $value): ?string
    {
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
