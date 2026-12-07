<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IngestEventRequest extends FormRequest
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
        $type = $this->input('type');

        $sourceRules = match ($type) {
            'feed' => ['required', 'string', Rule::in(['manual', 'schedule'])],
            'actuator' => ['required', 'string', Rule::in(['auto', 'manual', 'interlock', 'schedule'])],
            default => ['nullable', 'string'],
        };

        return [
            'device_uid' => ['required', 'string', 'exists:devices,uid'],
            'type' => ['required', 'string', Rule::in(['feed', 'actuator', 'sensor_fault'])],
            'at' => ['nullable', 'date'],

            'source' => $sourceRules,
            'duration_s' => ['required_if:type,feed', 'integer', 'min:0', 'max:3600'],
            'result' => ['required_if:type,feed', 'string', Rule::in(['ok', 'failed', 'skipped'])],
            'reason' => ['nullable', 'string', 'max:255'],
            'command_id' => ['nullable', 'uuid'],

            'actuator' => ['required_if:type,actuator', 'string', Rule::in(['heater', 'filter', 'feeder'])],
            'state' => ['required_if:type,actuator', 'boolean'],

            'sensor' => ['required_if:type,sensor_fault', 'string', 'max:50'],
        ];
    }
}
