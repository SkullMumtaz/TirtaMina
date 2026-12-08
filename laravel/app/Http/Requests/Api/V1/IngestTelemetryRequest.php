<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class IngestTelemetryRequest extends FormRequest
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
            'ph' => ['nullable', 'numeric'],
            'water_temp_c' => ['nullable', 'numeric'],
            'air_temp_c' => ['nullable', 'numeric'],
            'humidity_pct' => ['nullable', 'numeric'],
            'water_level_cm' => ['nullable', 'numeric'],
            'sensors_ok' => ['nullable', 'array'],
            'sensors_ok.ph' => ['nullable', 'boolean'],
            'sensors_ok.water_temp' => ['nullable', 'boolean'],
            'sensors_ok.dht' => ['nullable', 'boolean'],
            'sensors_ok.level' => ['nullable', 'boolean'],
            'actuators' => ['nullable', 'array'],
            'actuators.heater' => ['nullable', 'boolean'],
            'actuators.filter' => ['nullable', 'boolean'],
            'actuators.feeder_busy' => ['nullable', 'boolean'],
            'rssi' => ['nullable', 'integer', 'between:-127,0'],
            'fw' => ['nullable', 'string', 'max:32'],
            'uptime_s' => ['nullable', 'integer', 'min:0'],
            'recorded_at' => ['nullable', 'date'],
        ];
    }
}
