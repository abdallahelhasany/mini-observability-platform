<?php

namespace App\Http\Requests;

use App\Enums\IssueStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateIssueStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // authorised by IssuePolicy in the controller
    }

    public function rules(): array
    {
        return ['status' => ['required', Rule::enum(IssueStatus::class)]];
    }
}
