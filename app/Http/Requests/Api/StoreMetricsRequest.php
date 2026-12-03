<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class StoreMetricsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'metrics' => ['required', 'array', 'min:1', 'max:1000'],
            'metrics.*' => ['array'],
            'metrics.*.endpoint' => ['required', 'string', 'max:255'],
            'metrics.*.status' => ['required', 'integer', 'between:100,599'],
            'metrics.*.duration_ms' => ['required', 'numeric', 'min:0', 'max:3600000'],
            'metrics.*.recorded_at' => ['nullable', 'date', 'before_or_equal:'.now()->addMinutes(5)->toIso8601String()],
        ];
    }
}
