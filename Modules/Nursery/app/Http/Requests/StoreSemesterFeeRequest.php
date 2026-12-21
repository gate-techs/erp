<?php

namespace Modules\Nursery\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreSemesterFeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('academic.fees.create') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'nursery_id'  => ['required', 'integer', 'exists:nurseries,id'],
            'branch_id'   => ['nullable', 'integer', 'exists:nursery_branches,id'],
            'semester_id' => ['nullable', 'integer', 'exists:semesters,id'],
            'stage_id'    => ['nullable', 'integer', 'exists:stages,id'],
            'title_en'    => ['required', 'string', 'max:191'],
            'title_ar'    => ['required', 'string', 'max:191'],
            'body_en'     => ['nullable', 'string'],
            'body_ar'     => ['nullable', 'string'],
            'fee'         => ['required', 'numeric', 'min:0'],
            'sort'        => ['required', 'integer', 'min:0'],
            'status'      => ['required', 'in:0,1'],
        ];
    }
}
