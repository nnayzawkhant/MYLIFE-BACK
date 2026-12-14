<?php

namespace App\Http\Requests\Api\V1\Memories;

use App\Models\Memory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MemoryIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'string', 'max:180'],
            'type' => ['sometimes', Rule::in(Memory::TYPES)],
            'category_uuid' => ['sometimes', 'uuid'],
            'tag_uuid' => ['sometimes', 'uuid'],
            'favorite' => ['sometimes', 'boolean'],
            'archived' => ['sometimes', 'boolean'],
            'from_date' => ['sometimes', 'date_format:Y-m-d'],
            'to_date' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from_date'],
            'sort_by' => ['sometimes', Rule::in(['memory_date', 'title', 'created_at', 'updated_at'])],
            'sort_direction' => ['sometimes', Rule::in(['asc', 'desc'])],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
