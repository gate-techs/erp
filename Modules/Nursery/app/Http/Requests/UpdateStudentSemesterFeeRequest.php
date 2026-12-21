<?php

namespace Modules\Nursery\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateStudentSemesterFeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (!$user) {
            return false;
        }

        return $user->can('academic.student-fees.create') || $user->can('academic.student-fees.view');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'student_id'      => ['required', 'integer', 'exists:students,id'],
            'semester_fee_id' => ['required', 'integer', 'exists:semester_fees,id'],
            'months_count'    => ['required', 'integer', 'min:1', 'max:60'],
        ];
    }
}
