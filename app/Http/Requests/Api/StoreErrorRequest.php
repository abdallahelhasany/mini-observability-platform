<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class StoreErrorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'exception_class' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:5000'],
            'stack_trace' => ['required', 'string', 'max:100000'],
            'endpoint' => ['nullable', 'string', 'max:255'],
            'release' => ['nullable', 'string', 'max:64'],
            'user_ref' => ['nullable', 'string', 'max:255'],
            'occurred_at' => ['nullable', 'date', 'before_or_equal:'.now()->addMinutes(5)->toIso8601String()],
        ];
    }
}
