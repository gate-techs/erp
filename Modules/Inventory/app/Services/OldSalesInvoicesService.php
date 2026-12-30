<?php

namespace Modules\Inventory\Services;

use Modules\Accounting\Enums\AccountType;
use Modules\Accounting\Models\JournalEntry;
use Modules\Accounting\Models\JournalEntryLine;
use Modules\Accounting\Support\StudentFeeDocument;
use Modules\Inventory\Models\SalesInvoice;
use Modules\Inventory\Repositories\Contracts\SalesInvoiceRepositoryInterface;

/**
 * Makes the sales invoices of the old books from their journal entries, and links the receipts that paid them.
 * The books have no items or quantities, so a line is an income account and its amount; the sale of a fixed asset
 * has only its gain as income, so its line is the text of the entry and the price. Safe to run again.
 */
class OldSalesInvoicesService
{
    private const CHUNK = 500;

    private const ROUNDING = 0.0005;

    public function __construct(protected SalesInvoiceRepositoryInterface $repository) {}

    //------------------------------------------
    /** @return array{invoices: int, receipts: int, unmatched: int} */
    public function import(): array
    {
        return $this->repository->transaction(function () {
            $known = $this->repository->idsByNumber();
            $invoices = 0;
            $last = 0;

            while (($entries = $this->repository->oldEntries($last, self::CHUNK))->isNotEmpty()) {
                foreach ($entries as $entry) {
                    $this->save($entry, $known->get("{$entry->entity_id}|{$entry->entry_number}"));
                    $invoices++;
                }
                $last = $entries->last()->id;
            }

            return ['invoices' => $invoices, ...$this->linkReceipts()];
        });
    }

    //------------------------------------------
    private function save(JournalEntry $entry, ?int $id): void
    {
        $customer = $entry->lines->firstWhere('partner_name', '!=', null);
        $total = round($customer->debit - $customer->credit, 4);
        // The books keep the income and its cost in one group of accounts: the income is on the side opposite to the customer
        [$income, $cost] = $entry->lines
            ->reject(fn (JournalEntryLine $line) => $line->is($customer) || $line->account?->account_type === AccountType::ASSET)
            ->partition(fn (JournalEntryLine $line) => ($line->credit - $line->debit) * $total > 0);
        $data = [
            'entity_id' => $entry->entity_id,
            'invoice_number' => $entry->entry_number,
            'status' => $entry->is_reversed ? SalesInvoice::STATUS_CANCELLED : SalesInvoice::STATUS_POSTED,
            'invoice_date' => $entry->entry_date->toDateString(),
            'customer_name' => $customer->partner_name ?? '—',
            'cost_center_id' => $entry->lines->firstWhere('cost_center_id', '!=', null)?->cost_center_id,
            'total_amount' => $total,
            'cost_amount' => round($cost->sum(fn (JournalEntryLine $line) => $line->debit - $line->credit), 4),
            'journal_entry_id' => $entry->id,
        ];
        $invoice = $id ? $this->repository->update($this->repository->lock($id), $data) : $this->repository->create($data);

        if (abs($income->sum(fn (JournalEntryLine $line) => $line->credit - $line->debit) - $total) > self::ROUNDING) {
            $this->repository->replaceLines($invoice, [[
                'description' => mb_substr((string) $entry->narration, 0, 255),
                'income_account_id' => $income->first()?->account_id,
                'unit_price' => $total,
                'line_total' => $total,
            ]]);

            return;
        }

        $this->repository->replaceLines($invoice, $income->map(fn (JournalEntryLine $line) => [
            'income_account_id' => $line->account_id,
            'unit_price' => round($line->credit - $line->debit, 4),
            'line_total' => round($line->credit - $line->debit, 4),
        ])->values()->all());
    }

    //------------------------------------------
    /** @return array{receipts: int, unmatched: int} */
    private function linkReceipts(): array
    {
        $known = $this->repository->idsByNumber();
        $paid = [];
        $unmatched = 0;

        foreach ($this->repository->customerReceiptLines() as $line) {
            $documents = StudentFeeDocument::amountsPaid($line->description, $line->narration, (float) $line->credit)
                ?: $this->paidTogether($line);

            foreach ($documents as $number => $amount) {
                $invoiceId = $known->get("{$line->entity_id}|{$number}");
                $invoiceId ? $paid[$invoiceId][$line->id] = ($paid[$invoiceId][$line->id] ?? 0) + $amount : $unmatched++;
            }
        }

        foreach ($paid as $invoiceId => $entries) {
            foreach ($entries as $entryId => $amount) {
                $this->repository->addReceipt($invoiceId, $entryId, round($amount, 4));
            }
        }

        return ['receipts' => array_sum(array_map('count', $paid)), 'unmatched' => $unmatched];
    }

    //------------------------------------------
    /** A receipt that names no invoice paid all the invoices of its customer when it is exactly their total. */
    private function paidTogether(object $line): array
    {
        $invoices = $this->repository->oldInvoicesOf($line->entity_id, $line->customer_name);

        return abs(array_sum($invoices) - $line->credit) <= self::ROUNDING ? $invoices : [];
    }
}
