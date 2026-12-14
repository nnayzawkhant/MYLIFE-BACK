<?php

namespace App\Http\Requests\Api\V1\Categories;

use App\Services\Categories\CategoryService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReorderCategoriesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(CategoryService::TYPES)],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.uuid' => ['required', 'uuid', 'distinct'],
            'items.*.sort_order' => ['required', 'integer', 'min:0', 'max:1000000', 'distinct'],
        ];
    }
}
