<?php

namespace App\Http\Requests\Api\V1\Dashboard;

use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

class DashboardUpcomingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'start_date' => [
                'sometimes',
                'required_with:end_date',
                'date_format:Y-m-d',
            ],
            'end_date' => [
                'sometimes',
                'required_with:start_date',
                'date_format:Y-m-d',
                'after_or_equal:start_date',
            ],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'type' => ['sometimes', 'required', 'in:tasks,events,reminders'],
            'timezone' => ['sometimes', 'required', 'timezone'],
        ];
    }

    public function withValidator(ValidatorContract $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $this->filled('start_date') || ! $this->filled('end_date')) {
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
