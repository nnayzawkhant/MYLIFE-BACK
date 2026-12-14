<?php

namespace App\Http\Controllers\Api\V1\Sync;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Sync\SyncChangesRequest;
use App\Http\Resources\Api\V1\Finance\TransactionResource;
use App\Http\Resources\Api\V1\Finance\WalletResource;
use App\Http\Resources\Api\V1\Memories\MemoryAttachmentResource;
use App\Http\Resources\Api\V1\Memories\MemoryResource;
use App\Models\Category;
use App\Models\FinanceTransaction;
use App\Models\Memory;
use App\Models\MemoryAttachment;
use App\Models\Tag;
use App\Models\User;
use App\Models\Wallet;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SyncController extends Controller
{
    public function changes(SyncChangesRequest $request): JsonResponse
    {
        $user = $this->user($request);
        $validated = $request->validated();
        $since = isset($validated['since'])
            ? CarbonImmutable::parse($validated['since'])->utc()
            : CarbonImmutable::createFromTimestamp(0, 'UTC');
        $asOf = CarbonImmutable::now('UTC');
        $page = (int) ($validated['page'] ?? 1);
        $perPage = (int) ($validated['per_page'] ?? 100);

        $memories = Memory::withTrashed()
            ->where('user_id', $user->id)
            ->where(function ($query) use ($since): void {
                $query->where('updated_at', '>', $since)
                    ->orWhere('deleted_at', '>', $since);
            })
            ->where('updated_at', '<=', $asOf)
            ->orWhere(function ($query) use ($user, $since, $asOf): void {
                $query->where('user_id', $user->id)
                    ->where('deleted_at', '>', $since)
                    ->where('deleted_at', '<=', $asOf);
            })
            ->with(['category', 'attachments' => fn ($query) => $query->withTrashed(), 'tags'])
            ->orderBy('updated_at')
            ->forPage($page, $perPage)
            ->get();
        $transactions = FinanceTransaction::withTrashed()
            ->where('user_id', $user->id)
            ->where(function ($query) use ($since): void {
                $query->where('updated_at', '>', $since)
                    ->orWhere('deleted_at', '>', $since);
            })
            ->where('updated_at', '<=', $asOf)
            ->orWhere(function ($query) use ($user, $since, $asOf): void {
                $query->where('user_id', $user->id)
                    ->where('deleted_at', '>', $since)
                    ->where('deleted_at', '<=', $asOf);
            })
            ->with(['wallet', 'categoryModel', 'attachments' => fn ($query) => $query->withTrashed()])
            ->orderBy('updated_at')
            ->forPage($page, $perPage)
            ->get();
        $wallets = Wallet::withTrashed()
            ->where('user_id', $user->id)
            ->where(function ($query) use ($since): void {
                $query->where('updated_at', '>', $since)
                    ->orWhere('deleted_at', '>', $since);
            })
            ->where('updated_at', '<=', $asOf)
            ->orWhere(function ($query) use ($user, $since, $asOf): void {
                $query->where('user_id', $user->id)
                    ->where('deleted_at', '>', $since)
                    ->where('deleted_at', '<=', $asOf);
            })
            ->orderBy('updated_at')
            ->forPage($page, $perPage)
            ->get();
        $attachments = MemoryAttachment::withTrashed()
            ->where('user_id', $user->id)
            ->where(function ($query) use ($since): void {
                $query->where('updated_at', '>', $since)
                    ->orWhere('deleted_at', '>', $since);
            })
            ->where('updated_at', '<=', $asOf)
            ->orWhere(function ($query) use ($user, $since, $asOf): void {
                $query->where('user_id', $user->id)
                    ->where('deleted_at', '>', $since)
                    ->where('deleted_at', '<=', $asOf);
            })
            ->orderBy('updated_at')
            ->forPage($page, $perPage)
            ->get();
        $categories = Category::query()
            ->where('user_id', $user->id)
            ->where('updated_at', '>', $since)
            ->where('updated_at', '<=', $asOf)
            ->orderBy('updated_at')
            ->forPage($page, $perPage)
            ->get()
            ->map(fn (Category $category): array => [
                'uuid' => $category->uuid,
                'name' => $category->name,
                'type' => $category->type,
                'color' => $category->color,
                'is_active' => $category->is_active,
                'updated_at' => $category->updated_at?->utc()->toIso8601String(),
            ]);
        $tags = Tag::query()
            ->where('user_id', $user->id)
            ->where('updated_at', '>', $since)
            ->where('updated_at', '<=', $asOf)
            ->orderBy('updated_at')
            ->forPage($page, $perPage)
            ->get()
            ->map(fn (Tag $tag): array => [
                'uuid' => $tag->uuid,
                'name' => $tag->name,
                'color' => $tag->color,
                'updated_at' => $tag->updated_at?->utc()->toIso8601String(),
            ]);

        return response()->json([
            'success' => true,
            'message' => 'Synchronization changes retrieved',
            'data' => [
                'memories' => MemoryResource::collection($memories)->resolve($request),
                'transactions' => TransactionResource::collection($transactions)->resolve($request),
                'wallets' => WalletResource::collection($wallets)->resolve($request),
                'attachments' => MemoryAttachmentResource::collection($attachments)->resolve($request),
                'categories' => $categories->values(),
                'tags' => $tags->values(),
                'as_of' => $asOf->toIso8601String(),
                'page' => $page,
                'per_page' => $perPage,
                'has_more' => $memories->count() === $perPage
                    || $transactions->count() === $perPage
                    || $wallets->count() === $perPage
                    || $attachments->count() === $perPage
                    || $categories->count() === $perPage
                    || $tags->count() === $perPage,
            ],
            'meta' => [],
        ]);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
