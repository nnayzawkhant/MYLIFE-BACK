<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePreferencesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'language' => ['sometimes', 'required', 'in:my,en'],
            'theme' => ['sometimes', 'required', 'in:light,dark,system'],
            'currency' => ['sometimes', 'required', 'regex:/^[A-Z]{3}$/'],
            'timezone' => ['sometimes', 'required', 'timezone'],
            'date_format' => ['sometimes', 'required', 'in:yyyy-MM-dd,dd/MM/yyyy,MM/dd/yyyy'],
            'notification_enabled' => ['sometimes', 'required', 'boolean'],
            'notification_preferences' => ['sometimes', 'nullable', 'array'],
        ];
    }
}
