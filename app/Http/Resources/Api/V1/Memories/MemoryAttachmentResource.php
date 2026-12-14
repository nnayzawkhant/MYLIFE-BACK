<?php

namespace App\Http\Resources\Api\V1\Memories;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MemoryAttachmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'attachment_type' => $this->attachment_type,
            'original_name' => $this->original_name,
            'mime_type' => $this->mime_type,
            'file_size' => $this->file_size,
            'duration_seconds' => $this->duration_seconds,
            'download_url' => route('memory-attachments.download', ['uuid' => $this->uuid]),
            'deleted_at' => $this->deleted_at?->utc()->toIso8601String(),
            'created_at' => $this->created_at?->utc()->toIso8601String(),
        ];
    }
}
