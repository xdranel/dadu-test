<?php

namespace App\Http\Requests;

use App\Models\Lecturer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateLecturerRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $lecturerParam = $this->route('lecturer');
        $lecturer = $lecturerParam instanceof Lecturer
            ? $lecturerParam
            : Lecturer::find($lecturerParam);
        $id = $lecturer?->id ?? $lecturerParam;

        $allowedActiveStatuses = Lecturer::ACTIVE_STATUS_OPTIONS;
        if ($lecturer && filled($lecturer->active_status) && ! in_array($lecturer->active_status, $allowedActiveStatuses, true)) {
            $allowedActiveStatuses[] = $lecturer->active_status;
        }

        $allowedEmploymentStatuses = Lecturer::EMPLOYMENT_STATUS_OPTIONS;
        if ($lecturer && filled($lecturer->employment_status) && ! in_array($lecturer->employment_status, $allowedEmploymentStatuses, true)) {
            $allowedEmploymentStatuses[] = $lecturer->employment_status;
        }

        return [
            'name'              => ['required', 'string', 'max:255'],
            'lecturer_code'     => ['required', 'string', 'max:10', Rule::unique('lecturers', 'lecturer_code')->ignore($id)],
            'active_status'     => ['nullable', 'string', 'max:50', Rule::in($allowedActiveStatuses)],
            'study_program'     => ['nullable', 'string', 'max:100'],
            'nip_ypt'           => ['nullable', 'string', 'max:50'],
            'nidn'              => ['nullable', 'string', 'max:50'],
            'nuptk'             => ['nullable', 'string', 'max:50'],
            'employment_status' => ['nullable', 'string', 'max:50', Rule::in($allowedEmploymentStatuses)],
            'front_title'       => ['nullable', 'string', 'max:50'],
            'back_title'        => ['nullable', 'string', 'max:50'],
            'jfa'               => ['nullable', 'string', 'max:100'],
            'academic_interest' => ['nullable', 'string', 'max:255'],
            'email_domain'      => ['nullable', 'email', 'max:255'],
            'phone'             => ['nullable', 'string', 'max:30'],
            'coe'               => ['nullable', 'string', 'max:150'],
            'kk'                => ['nullable', 'string', 'max:150'],
        ];
    }
}
