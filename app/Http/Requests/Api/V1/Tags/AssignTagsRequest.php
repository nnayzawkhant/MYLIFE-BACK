<?php

namespace App\Http\Requests\Api\V1\Tags;

use Illuminate\Foundation\Http\FormRequest;

class AssignTagsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'tag_uuids' => ['present', 'array', 'max:50'],
            'tag_uuids.*' => ['required', 'uuid', 'distinct'],
        ];
    }
}
