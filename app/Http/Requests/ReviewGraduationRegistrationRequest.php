<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReviewGraduationRegistrationRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->input('action') !== 'confirm_approval' || $this->filled('status')) {
            return;
        }

        $registration = $this->route('graduation_registration');
        $predicate = $registration->submitted_payload['honors_predicate'] ?? $registration->honors_predicate ?? 'none';

        $this->merge([
            'action' => 'approved',
            'status' => 'approved',
            'is_free_of_sanction' => true,
            'cumlaude_verified_by_admin' => $predicate !== 'none',
        ]);
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status'       => ['required_without:action', 'nullable', 'string', 'in:approved,needs_review,rejected,approve,reject'],
            'action'       => ['required_without:status', 'nullable', 'string', 'in:approve,reject,needs_review,approved,rejected'],
            'review_notes' => ['nullable', 'string', 'max:2000'],
            'is_free_of_sanction' => ['nullable', 'boolean'],
            'cumlaude_verified_by_admin' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'status.in'    => 'Status review tidak valid.',
            'action.in'    => 'Aksi review tidak valid.',
        ];
    }
}
