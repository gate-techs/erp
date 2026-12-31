<?php

namespace Modules\Accounting\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Accounting\Services\LedgerReportService;
use Modules\Accounting\Support\LedgerColumns;

class SaveReportLayoutRequest extends FormRequest
{
    //--------------------------------------------------
    public function rules(): array
    {
        return [
            'columns' => ['sometimes', 'array', 'required_with:hidden'],
            'columns.*' => ['string', 'distinct', Rule::in(LedgerColumns::all())],
            // At least one column stays
            'hidden' => ['sometimes', 'array', 'max:' . (count(LedgerColumns::all()) - 1)],
            'hidden.*' => ['string', 'distinct', Rule::in(LedgerColumns::all())],
            'group_by' => ['sometimes', Rule::in(LedgerReportService::GROUPINGS)],
        ];
    }
}
