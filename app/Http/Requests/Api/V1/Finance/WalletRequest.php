<?php

namespace App\Http\Requests\Api\V1\Finance;

use Illuminate\Foundation\Http\FormRequest;

class WalletRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'client_uuid' => ['sometimes', 'uuid'],
            'name' => ['required', 'string', 'max:100'],
            'currency' => ['required', 'regex:/^[A-Z]{3}$/'],
            'opening_balance' => ['sometimes', 'numeric', 'min:0', 'max:9999999999999999.9999'],
        ];
    }
}
