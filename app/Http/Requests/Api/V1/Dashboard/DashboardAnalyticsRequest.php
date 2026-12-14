<?php

namespace App\Http\Requests\Api\V1\Dashboard;

use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class DashboardAnalyticsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'period' => ['sometimes', 'required', Rule::in(['week', 'month', 'year', 'custom'])],
            'start_date' => [
                'required_if:period,custom',
                'nullable',
                'date_format:Y-m-d',
            ],
            'end_date' => [
                'required_if:period,custom',
                'nullable',
                'date_format:Y-m-d',
                'after_or_equal:start_date',
            ],
            'timezone' => ['sometimes', 'required', 'timezone'],
            'currency' => ['sometimes', 'required', 'regex:/^[A-Z]{3}$/'],
        ];
    }

    public function withValidator(ValidatorContract $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (
                $this->input('period') !== 'custom'
                || ! $this->filled('start_date')
                || ! $this->filled('end_date')
            ) {
                return;
            }
            if (
                $validator->errors()->has('start_date')
                || $validator->errors()->has('end_date')
            ) {
                return;
            }

            $start = Carbon::createFromFormat('!Y-m-d', $this->input('start_date'));
            $end = Carbon::createFromFormat('!Y-m-d', $this->input('end_date'));

            if ($start !== false && $end !== false && $start->diffInDays($end) > 365) {
                $validator->errors()->add('end_date', 'The date range may not exceed 366 days.');
            }
        });
    }
}
