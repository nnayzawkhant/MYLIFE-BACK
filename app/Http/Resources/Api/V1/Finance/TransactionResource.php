<?php

namespace App\Http\Resources\Api\V1\Finance;

use App\Http\Resources\Api\V1\Memories\MemoryAttachmentResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'client_uuid' => $this->client_uuid,
            'type' => $this->type,
            'amount' => (string) $this->amount,
            'currency' => $this->currency,
            'category' => $this->categoryModel?->name ?? $this->category,
            'category_uuid' => $this->categoryModel?->uuid,
            'wallet' => $this->whenLoaded('wallet', fn () => $this->wallet === null ? null : [
                'uuid' => $this->wallet->uuid,
                'name' => $this->wallet->name,
                'currency' => $this->wallet->currency,
            ]),
            'description' => $this->description,
            'occurred_at' => $this->occurred_at?->utc()->toIso8601String(),
            'attachments' => MemoryAttachmentResource::collection($this->whenLoaded('attachments')),
            'deleted_at' => $this->deleted_at?->utc()->toIso8601String(),
            'created_at' => $this->created_at?->utc()->toIso8601String(),
            'updated_at' => $this->updated_at?->utc()->toIso8601String(),
        ];
    }
}
