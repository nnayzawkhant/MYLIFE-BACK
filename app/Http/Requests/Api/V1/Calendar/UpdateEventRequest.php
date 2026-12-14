<?php

namespace App\Http\Requests\Api\V1\Calendar;

use App\Models\Event;
use DateTimeZone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:180'],
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'location' => ['sometimes', 'nullable', 'string', 'max:500'],
            'category_id' => ['sometimes', 'nullable', 'uuid'],
            'tag_ids' => ['sometimes', 'array', 'max:50'],
            'tag_ids.*' => ['required', 'uuid', 'distinct'],
            'start_at' => ['sometimes', 'required', 'date'],
            'end_at' => ['sometimes', 'required', 'date'],
            'is_all_day' => ['sometimes', 'boolean'],
            'timezone' => ['sometimes', 'nullable', 'string', Rule::in(DateTimeZone::listIdentifiers())],
            'color' => ['sometimes', 'nullable', 'regex:/^#[A-Fa-f0-9]{6}$/'],
            'status' => ['sometimes', Rule::in(Event::STATUSES)],
            'recurrence' => ['sometimes', 'nullable', 'array'],
            'recurrence.frequency' => ['required_with:recurrence', Rule::in(Event::RECURRENCES)],
            'recurrence.interval' => ['sometimes', 'integer', 'min:1', 'max:365'],
            'recurrence.end_date' => ['required_with:recurrence.frequency', 'date_format:Y-m-d'],
            'recurrence.weekdays' => ['sometimes', 'array', 'min:1', 'max:7'],
            'recurrence.weekdays.*' => ['required', 'integer', 'between:1,7', 'distinct'],
            'recurrence.month_day' => ['sometimes', 'integer', 'between:1,31'],
        ];
    }
}
