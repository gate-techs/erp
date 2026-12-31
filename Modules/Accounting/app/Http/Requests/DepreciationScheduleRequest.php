<?php

namespace Modules\Accounting\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DepreciationScheduleRequest extends FormRequest
{
    public const STATUSES = ['pending', 'draft', 'posted'];

    //--------------------------------------------------
    public function authorize(): bool
    {
        return true;
    }

    //--------------------------------------------------
    /**
     * A DataTable sends its search as an array, the report page as text.
     */
    protected function prepareForValidation(): void
    {
        if (is_array($this->input('search'))) {
            $this->merge(['search' => $this->input('search.value')]);
        }
    }

    //--------------------------------------------------
    public function rules(): array
    {
        return [
            'entity_id' => ['nullable', 'integer'],
            'cost_center_id' => ['nullable', 'integer'],
            'asset_id' => ['nullable', 'integer'],
            'from_date' => ['nullable', 'date_format:Y-m-d'],
            'to_date' => ['nullable', 'date_format:Y-m-d'],
            'period' => ['nullable', 'date_format:Y-m'],
            'search' => ['nullable', 'string', 'max:191'],
            'status' => ['nullable', Rule::in(['all', ...self::STATUSES])],
        ];
    }

    //--------------------------------------------------
    /**
     * Every filter with its value or its default; null means all.
     *
     * @return array<string, mixed>
     */
    public function filters(): array
    {
        $input = $this->validated();
        $status = $input['status'] ?? 'all';

        return [
            'entity_id' => $input['entity_id'] ?? null,
            'cost_center_id' => $input['cost_center_id'] ?? null,
            'asset_id' => $input['asset_id'] ?? null,
            'from_date' => $input['from_date'] ?? now()->startOfYear()->toDateString(),
            'to_date' => $input['to_date'] ?? now()->addYear()->endOfYear()->toDateString(),
            'period' => $input['period'] ?? null,
            'search' => $input['search'] ?? null,
            'status' => $status === 'all' ? null : $status,
        ];
    }
}
