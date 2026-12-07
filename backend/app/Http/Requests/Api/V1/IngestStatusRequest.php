<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IngestStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (! $this->filled('device_uid') && $this->filled('device_code')) {
            $this->merge(['device_uid' => $this->input('device_code')]);
        }
    }

    public function rules(): array
    {
        return [
            'device_uid' => ['required', 'string', 'exists:devices,uid'],
            'status' => ['required', 'string', Rule::in(['online', 'offline'])],
        ];
    }
}
