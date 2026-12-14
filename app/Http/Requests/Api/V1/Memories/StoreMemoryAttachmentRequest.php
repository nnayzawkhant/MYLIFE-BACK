<?php

namespace App\Http\Requests\Api\V1\Memories;

use Illuminate\Foundation\Http\FormRequest;

class StoreMemoryAttachmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'client_uuid' => ['required', 'uuid'],
            'file' => [
                'required',
                'file',
                'max:51200',
                'mimes:jpg,jpeg,png,webp,gif,pdf,doc,docx,xls,xlsx,ppt,pptx,txt,mp3,m4a,wav,aac,ogg',
            ],
            'duration_seconds' => ['nullable', 'integer', 'min:1', 'max:86400'],
        ];
    }
}
