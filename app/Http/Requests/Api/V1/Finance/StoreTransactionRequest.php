<?php

namespace App\Http\Requests\Api\V1\Finance;

use App\Models\FinanceTransaction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'client_uuid' => ['required', 'uuid'],
            'type' => ['required', Rule::in(FinanceTransaction::TYPES)],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999999.9999'],
            'category' => ['required', 'string', 'max:80'],
            'category_uuid' => ['nullable', 'uuid'],
            'wallet_uuid' => ['required', 'uuid'],
            'currency' => ['sometimes', 'required', 'regex:/^[A-Z]{3}$/'],
            'description' => ['nullable', 'string', 'max:180'],
            'occurred_at' => ['required', 'date'],
        ];
    }
}
