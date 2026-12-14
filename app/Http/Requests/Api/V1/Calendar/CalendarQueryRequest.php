<?php

namespace App\Http\Requests\Api\V1\Calendar;

use App\Models\Event;
use App\Models\Task;
use DateTimeZone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class CalendarQueryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'date' => ['sometimes', 'date_format:Y-m-d'],
            'start_date' => ['sometimes', 'date_format:Y-m-d'],
            'end_date' => ['sometimes', 'date_format:Y-m-d'],
            'year' => ['sometimes', 'integer', 'between:1970,2200'],
            'month' => ['sometimes', 'integer', 'between:1,12'],
            'timezone' => ['sometimes', 'string', Rule::in(DateTimeZone::listIdentifiers())],
            'include_tasks' => ['sometimes', 'boolean'],
            'include_events' => ['sometimes', 'boolean'],
            'status' => ['sometimes', Rule::in(array_merge(Event::STATUSES, Task::STATUSES))],
            'priority' => ['sometimes', Rule::in(Task::PRIORITIES)],
            'category_id' => ['sometimes', 'uuid'],
            'search' => ['sometimes', 'string', 'max:180'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $start = $this->input('start_date');
            $end = $this->input('end_date');
            if (is_string($start) && is_string($end) && $end < $start) {
                $validator->errors()->add('end_date', 'The end date must be on or after the start date.');
            }
        });
    }
}
