<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class MoveIssueRequest extends FormRequest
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
            'target_column_id' => ['required', 'integer', 'exists:columns,id'],
            'prev_position' => ['nullable', 'numeric'],
            'next_position' => ['nullable', 'numeric'],
            'prev_issue_id' => ['nullable', 'integer'],
            'next_issue_id' => ['nullable', 'integer'],
            'simulate_failure' => ['sometimes', 'boolean'],
        ];
    }
}
