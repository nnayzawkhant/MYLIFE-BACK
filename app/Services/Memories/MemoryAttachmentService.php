<?php

namespace App\Services\Memories;

use App\Models\FinanceTransaction;
use App\Models\Memory;
use App\Models\MemoryAttachment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class MemoryAttachmentService
{
    public function storeForMemory(
        User $user,
        Memory $memory,
        string $clientUuid,
        UploadedFile $file,
        ?int $durationSeconds = null,
    ): MemoryAttachment {
        return $this->store($user, 'memory', $memory->uuid, $memory->id, null, $clientUuid, $file, $durationSeconds);
    }

    public function storeForTransaction(
        User $user,
        FinanceTransaction $transaction,
        string $clientUuid,
        UploadedFile $file,
    ): MemoryAttachment {
        return $this->store(
            $user,
            'transaction',
            $transaction->uuid,
            null,
            $transaction->id,
            $clientUuid,
            $file,
        );
    }

    public function forUser(User $user, string $uuid): MemoryAttachment
    {
        return MemoryAttachment::query()
            ->where('user_id', $user->id)
            ->where('uuid', $uuid)
            ->firstOrFail();
    }

    public function deleteFile(MemoryAttachment $attachment): void
    {
        if (Storage::disk('local')->exists($attachment->storage_path) &&
            ! Storage::disk('local')->delete($attachment->storage_path)) {
            throw new RuntimeException('The attachment file could not be deleted.');
        }
    }

    private function store(
        User $user,
        string $recordType,
        string $recordUuid,
        ?int $memoryId,
        ?int $transactionId,
        string $clientUuid,
        UploadedFile $file,
        ?int $durationSeconds = null,
    ): MemoryAttachment {
        $checksum = hash_file('sha256', $file->getRealPath());
        if (! is_string($checksum)) {
            throw new RuntimeException('The uploaded file could not be verified.');
        }
        $existing = MemoryAttachment::query()
            ->where('user_id', $user->id)
            ->where('client_uuid', $clientUuid)
            ->first();
        if ($existing !== null) {
            if ($existing->memory_id !== $memoryId ||
                $existing->transaction_id !== $transactionId ||
                ! hash_equals($existing->checksum, $checksum)) {
                throw ValidationException::withMessages([
                    'client_uuid' => ['This attachment identifier is already in use for different content.'],
                ]);
            }

            return $existing;
        }
        $mimeType = $file->getMimeType() ?: 'application/octet-stream';
        $type = str_starts_with($mimeType, 'image/')
            ? 'image'
            : (str_starts_with($mimeType, 'audio/') ? 'audio' : 'document');
        $extension = $file->guessExtension() ?: 'bin';
        $path = "memories/{$user->id}/{$recordType}/{$recordUuid}/{$clientUuid}.{$extension}";
        $storedPath = Storage::disk('local')->putFileAs(dirname($path), $file, basename($path));
        if (! is_string($storedPath) || $storedPath === '') {
            throw new RuntimeException('The attachment could not be stored.');
        }

        return MemoryAttachment::query()->create([
            'client_uuid' => $clientUuid,
            'user_id' => $user->id,
            'memory_id' => $memoryId,
            'transaction_id' => $transactionId,
            'attachment_type' => $type,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'storage_path' => $storedPath,
            'mime_type' => $mimeType,
            'file_size' => $file->getSize(),
            'duration_seconds' => $durationSeconds,
            'checksum' => $checksum,
        ]);
    }
}
