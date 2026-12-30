<?php

namespace Modules\Inventory\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Inventory\Services\SalesInvoiceService;

class StoreSalesInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    //------------------------------------------
    protected function prepareForValidation(): void
    {
        // One JSON field: hundreds of lines would pass PHP's limit on the number of fields, and be cut in silence
        if (is_string($this->input('lines'))) {
            $this->merge(['lines' => json_decode($this->input('lines'), true) ?: []]);
        }
    }

    //------------------------------------------
    public function rules(): array
    {
        return [
            'entity_id' => ['required', 'integer', 'exists:entities,id'],
            'invoice_date' => ['required', 'date_format:Y-m-d'],
            'customer_name' => ['required', 'string', 'max:191'],
            'student_id' => ['nullable', 'integer', 'exists:students,id'],
            'warehouse_id' => ['nullable', 'integer'],
            'cost_center_id' => ['nullable', 'integer', Rule::exists('accounting_cost_centers', 'id')->where('entity_id', (int) $this->input('entity_id'))],
            'notes' => ['nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array', 'min:1', 'max:' . SalesInvoiceService::MAX_LINES],
            'lines.*.item_id' => ['nullable', 'integer'],
            'lines.*.description' => ['nullable', 'string', 'max:255'],
            'lines.*.income_account_id' => ['nullable', 'integer'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'lines.*.unit_price' => ['required', 'numeric', 'min:0', 'max:9999999'],
        ];
    }

    //------------------------------------------
    public function messages(): array
    {
        return [
            'invoice_date.*' => __('Enter the date.'),
            'customer_name.*' => __('Write the name of the customer.'),
            'notes.*' => __('The notes are too long.'),
            'lines.required' => __('Add at least one line.'),
            'lines.max' => __('The document has more than :count lines.', ['count' => SalesInvoiceService::MAX_LINES]),
            'lines.*.description.*' => __('The text of a line is too long.'),
            'lines.*.quantity.*' => __('Every line needs a quantity greater than zero.'),
            'lines.*.unit_price.*' => __('Every line needs a price.'),
        ];
    }
}
