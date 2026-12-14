<?php

namespace App\Http\Requests\Api\V1\Memories;

use App\Models\Memory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMemoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:180'],
            'description' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'memory_type' => ['sometimes', Rule::in(Memory::TYPES)],
            'category_uuid' => ['sometimes', 'nullable', 'uuid'],
            'tag_uuids' => ['sometimes', 'array', 'max:50'],
            'tag_uuids.*' => ['required', 'uuid', 'distinct'],
            'memory_date' => ['sometimes', 'nullable', 'date'],
            'is_favorite' => ['sometimes', 'boolean'],
            'is_archived' => ['sometimes', 'boolean'],
            'expected_updated_at' => ['sometimes', 'date'],
        ];
    }
}
