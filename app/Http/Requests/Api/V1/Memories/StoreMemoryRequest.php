<?php

namespace App\Http\Requests\Api\V1\Memories;

use App\Models\Memory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMemoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'client_uuid' => ['required', 'uuid'],
            'title' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:20000'],
            'memory_type' => ['required', Rule::in(Memory::TYPES)],
            'category_uuid' => ['nullable', 'uuid'],
            'tag_uuids' => ['sometimes', 'array', 'max:50'],
            'tag_uuids.*' => ['required', 'uuid', 'distinct'],
            'memory_date' => ['nullable', 'date'],
            'is_favorite' => ['sometimes', 'boolean'],
            'is_archived' => ['sometimes', 'boolean'],
        ];
    }
}
