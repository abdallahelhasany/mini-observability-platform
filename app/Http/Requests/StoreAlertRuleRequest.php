<?php

namespace App\Http\Requests;

use App\Enums\AlertType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAlertRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // authorised by AlertRulePolicy in the controller
    }

    public function rules(): array
    {
        $max = $this->input('type') === AlertType::ErrorRate->value ? 100 : 100000000;

        return [
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::enum(AlertType::class)],
            'endpoint' => ['nullable', 'string', 'max:255'],
            'threshold' => ['required', 'numeric', 'gt:0', 'max:'.$max],
            'window_minutes' => ['required', 'integer', 'between:1,1440'],
            'min_requests' => ['nullable', 'integer', 'between:1,1000000'],
        ];
    }
}
