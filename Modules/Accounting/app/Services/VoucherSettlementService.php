<?php

namespace Modules\Accounting\Services;

use Illuminate\Validation\ValidationException;
use Modules\Accounting\Enums\JournalEntryType;
use Modules\Accounting\Models\JournalEntry;
use Modules\Accounting\Models\JournalEntryLine;
use Modules\Accounting\Support\LedgerParty;
use Modules\Accounting\Support\StudentFeeDocument;
use Modules\Accounting\Support\VoucherText;
use Modules\Inventory\Services\PurchaseInvoiceService;
use Modules\Inventory\Services\SalesInvoiceService;

/**
 * What a voucher changes outside the books: the fees of the student, and the sales and purchase invoices it paid.
 * The entry is the source, so nothing is posted here.
 */
class VoucherSettlementService
{
    /** Marks the source reference of the vouchers made on the voucher screens. */
    public const SOURCE = 'VCH-';

    /** Received for school fees that have no open installment on the fees screen. */
    private float $notOnFees = 0.0;

    //--------------------------------------------------
    public function __construct(
        protected VoucherFeeService $fees,
        protected PurchaseInvoiceService $purchases,
        protected VoucherPartyService $parties,
        protected SalesInvoiceService $sales,
    ) {}

    //--------------------------------------------------
    public static function isVoucher(JournalEntry $entry): bool
    {
        return str_starts_with((string) $entry->source_reference, self::SOURCE);
    }

    //--------------------------------------------------
    public function settle(JournalEntry $entry, ?int $userId): void
    {
        $this->notOnFees = 0.0;

        // The other receipts and payments write their own documents
        if (! self::isVoucher($entry)) {
            return;
        }

        if ($entry->entry_type === JournalEntryType::RECEIPT) {
            $this->settleFees($entry);
            $this->settleSales($entry);
        } elseif ($entry->entry_type === JournalEntryType::PAYMENT) {
            $this->settleInvoices($entry, $userId);
        }
    }

    //--------------------------------------------------
    public function undo(JournalEntry $entry): void
    {
        if ($entry->entry_type === JournalEntryType::PAYMENT) {
            $this->purchases->removePaymentsOfEntry($entry->id);
        } elseif ($entry->entry_type === JournalEntryType::RECEIPT) {
            $this->sales->removeReceiptsOf($entry->id);
            $this->fees->removeReceipt($entry);
        }
    }

    //--------------------------------------------------
    public function notOnFees(): float
    {
        return round($this->notOnFees, 3);
    }

    //--------------------------------------------------
    protected function settleFees(JournalEntry $entry): void
    {
        foreach ($this->linesOf($entry, LedgerParty::STUDENT, 'credit')->groupBy('partner_id') as $studentId => $lines) {
            $paid = $lines->mapWithKeys(fn (JournalEntryLine $line) => [(string) StudentFeeDocument::paidBy($line->description) => (float) $line->credit])->except('');

            // Someone else may have paid the same fees since the voucher was written
            if ($document = $this->parties->overpaidDocument($entry->entity_id, $studentId, $paid->keys()->all())) {
                throw ValidationException::withMessages([
                    'lines' => [__('The amount for :document is more than what is left of it.', ['document' => $document])],
                ]);
            }

            foreach ($paid as $document => $amount) {
                if (StudentFeeDocument::schoolYear($document)) {
                    $this->notOnFees += $amount - $this->fees->recordReceipt($studentId, $document, $amount, $entry);
                }
            }
        }
    }

    //--------------------------------------------------
    protected function settleSales(JournalEntry $entry): void
    {
        foreach ($entry->lines->where('partner_type', LedgerParty::PARTNER_TYPES[LedgerParty::CUSTOMER]) as $line) {
            if ((float) $line->credit > 0 && $number = VoucherText::salesInvoiceOf($line->description)) {
                $this->sales->recordReceipt($entry->entity_id, $number, $entry->id, (float) $line->credit);
            }
        }
    }

    //--------------------------------------------------
    protected function settleInvoices(JournalEntry $entry, ?int $userId): void
    {
        $moneyAccountId = $entry->lines->sortByDesc('credit')->first()?->account_id;

        foreach ($this->linesOf($entry, LedgerParty::SUPPLIER, 'debit') as $line) {
            if ($number = VoucherText::invoiceOf($line->description)) {
                $this->purchases->recordVoucherPayment($entry->entity_id, $line->partner_id, $number, [
                    'payment_date' => $entry->entry_date->toDateString(),
                    'amount' => (float) $line->debit,
                    'payment_account_id' => $moneyAccountId,
                    'journal_entry_id' => $entry->id,
                    'reference' => $entry->reference,
                ], $userId);
            }
        }
    }

    //--------------------------------------------------
    protected function linesOf(JournalEntry $entry, string $party, string $side)
    {
        return $entry->lines
            ->where('partner_type', LedgerParty::PARTNER_TYPES[$party])
            ->whereNotNull('partner_id')
            ->filter(fn (JournalEntryLine $line) => (float) $line->{$side} > 0);
    }
}
