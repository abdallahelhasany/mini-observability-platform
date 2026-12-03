<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // authorised by ProjectPolicy in the controller
    }

    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:80']];
    }
}
