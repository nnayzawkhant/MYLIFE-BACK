<?php

namespace App\Http\Requests\Api\V1\Finance;

use App\Models\FinanceTransaction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type' => ['sometimes', Rule::in(FinanceTransaction::TYPES)],
            'amount' => ['sometimes', 'required', 'numeric', 'gt:0', 'max:9999999999999999.9999'],
            'category' => ['sometimes', 'required', 'string', 'max:80'],
            'category_uuid' => ['sometimes', 'nullable', 'uuid'],
            'wallet_uuid' => ['sometimes', 'required', 'uuid'],
            'currency' => ['sometimes', 'required', 'regex:/^[A-Z]{3}$/'],
            'description' => ['sometimes', 'nullable', 'string', 'max:180'],
            'occurred_at' => ['sometimes', 'required', 'date'],
            'expected_updated_at' => ['sometimes', 'date'],
        ];
    }
}
