<?php

namespace Modules\Accounting\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Accounting\Support\LedgerParty;

class StoreVoucherRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    //--------------------------------------------------
    protected function prepareForValidation(): void
    {
        // Every field is always there, empty or not
        $this->merge([
            'reference' => $this->input('reference'),
            'notes' => $this->input('notes'),
            'cost_center_id' => $this->input('cost_center_id'),
            'commission_amount' => $this->input('commission_amount'),
            'commission_account_id' => $this->input('commission_account_id'),
            'sales_invoice_id' => $this->input('sales_invoice_id'),
        ]);
    }

    //--------------------------------------------------
    public function rules(): array
    {
        return [
            'entity_id' => ['required', 'integer', 'exists:entities,id'],
            'entry_date' => ['required', 'date_format:Y-m-d'],
            'party_type' => ['required', Rule::in([LedgerParty::STUDENT, LedgerParty::SUPPLIER, LedgerParty::CUSTOMER])],
            'party_id' => ['nullable', 'integer', 'required_unless:party_type,' . LedgerParty::CUSTOMER],
            'party_name' => ['nullable', 'string', 'max:191', 'required_if:party_type,' . LedgerParty::CUSTOMER],
            'cash_account_id' => ['required', 'integer'],
            'account_id' => ['nullable', 'integer'],
            'cost_center_id' => ['nullable', 'integer', Rule::exists('accounting_cost_centers', 'id')->where('entity_id', (int) $this->input('entity_id'))],
            'commission_amount' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'commission_account_id' => ['nullable', 'integer'],
            'sales_invoice_id' => ['nullable', 'integer'],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array', 'max:200'],
            'lines.*.document' => ['nullable', 'string', 'max:191'],
            'lines.*.amount' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
        ];
    }

    //--------------------------------------------------
    public function messages(): array
    {
        return [
            'entry_date.*' => __('Enter the date of the voucher.'),
            'party_type.*' => __('Choose who the voucher is for.'),
            'party_id.*' => __('Choose who the voucher is for.'),
            'party_name.*' => __('Choose who the voucher is for.'),
            'cash_account_id.*' => __('Choose the cash or bank account.'),
            'commission_amount.*' => __('Enter the commission as a number.'),
            'commission_account_id.*' => __('Choose the account of the commission.'),
            'reference.*' => __('The reference is too long.'),
            'notes.*' => __('The notes are too long.'),
            'lines.*' => __('Enter the amount.'),
            'lines.*.amount.*' => __('Enter the amount.'),
        ];
    }
}
