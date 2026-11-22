<?php

namespace App\Http\Requests;

use App\Models\Issue;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateIssueRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'column_id' => ['sometimes', 'integer', 'exists:columns,id'],
            'title' => ['required', 'string', 'min:3', 'max:180'],
            'description' => ['nullable', 'string', 'max:2000'],
            'type' => ['required', 'string', Rule::in(Issue::TYPES)],
            'priority' => ['required', 'string', Rule::in(Issue::PRIORITIES)],
            'assignee_id' => ['nullable', 'integer', 'exists:members,id'],
            'simulate_failure' => ['sometimes', 'boolean'],
        ];
    }
}
