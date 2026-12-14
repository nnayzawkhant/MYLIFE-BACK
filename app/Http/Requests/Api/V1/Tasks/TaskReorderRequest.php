<?php

namespace App\Http\Requests\Api\V1\Tasks;

use Illuminate\Foundation\Http\FormRequest;

class TaskReorderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'parent_task_id' => ['nullable', 'uuid'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.uuid' => ['required', 'uuid', 'distinct'],
            'items.*.sort_order' => ['required', 'integer', 'min:0', 'max:1000000', 'distinct'],
        ];
    }
}
