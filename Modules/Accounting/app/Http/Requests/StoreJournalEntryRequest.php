<?php

namespace Modules\Accounting\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Accounting\Enums\JournalEntryType;

class StoreJournalEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Each line fills either debit or credit; treat the empty side as 0
     * (empty strings become null and would fail the numeric rule).
     */
    protected function prepareForValidation(): void
    {
        $lines = $this->input('lines');

        if (! is_array($lines)) {
            return;
        }

        foreach ($lines as $i => $line) {
            if (! is_array($line)) {
                continue;
            }
            foreach (['debit', 'credit'] as $side) {
                $value = $line[$side] ?? null;
                if ($value === null || $value === '') {
                    $lines[$i][$side] = 0;
                } elseif (is_string($value)) {
                    $lines[$i][$side] = str_replace([',', ' '], '', $value);
                }
            }
        }

        $this->merge(['lines' => $lines]);
    }

    public function rules(): array
    {
        return [
            'entity_id' => ['required', 'integer', 'exists:entities,id'],
            'journal_id' => ['required', 'integer', 'exists:journals,id'],
            'entry_date' => ['required', 'date'],
            'accounting_date' => ['nullable', 'date'],
            'reference' => ['nullable', 'string', 'max:100'],
            'entry_type' => ['nullable', 'string', Rule::in(JournalEntryType::values())],
            'currency' => ['nullable', 'string', 'max:10'],
            'exchange_rate' => ['nullable', 'numeric', 'min:0.000001'],
            'narration' => ['required', 'string', 'max:2000'],
            'post_immediately' => ['nullable', 'boolean'],

            // Lines array validation
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.account_id' => ['required', 'integer', 'exists:accounts,id'],
            'lines.*.cost_center_id' => ['nullable', 'integer', 'exists:accounting_cost_centers,id'],
            'lines.*.partner_id' => ['nullable', 'integer'],
            'lines.*.partner_type' => ['nullable', 'string', 'max:100'],
            'lines.*.partner_name' => ['nullable', 'string', 'max:255'],
            'lines.*.description' => ['nullable', 'string', 'max:500'],
            'lines.*.debit' => ['nullable', 'numeric', 'min:0'],
            'lines.*.credit' => ['nullable', 'numeric', 'min:0'],
            'lines.*.currency' => ['nullable', 'string', 'max:10'],
            'lines.*.amount_currency' => ['nullable', 'numeric'],

            // Attachments (multiple files of any document type + external links)
            'attachments' => ['nullable', 'array'],
            'attachments.*' => ['file', 'max:20480'],
            'attachment_links' => ['nullable', 'array'],
            'attachment_links.*.title' => ['nullable', 'string', 'max:255'],
            'attachment_links.*.url' => ['nullable', 'url', 'max:2000'],
        ];
    }
}
