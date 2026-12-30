<?php

namespace Modules\Accounting\Services;

use Modules\Accounting\Enums\VoucherType;
use Modules\Accounting\Repositories\Contracts\VoucherRepositoryInterface;
use Modules\Accounting\Support\LedgerParty;
use Modules\Accounting\Support\StudentFeeDocument;
use Modules\Inventory\Repositories\Contracts\PurchaseInvoiceRepositoryInterface;
use Modules\Inventory\Services\SalesInvoiceService;

/** Who a voucher is for: the account they have in the books, and what is left on them. */
class VoucherPartyService
{
    /** Differences below this are rounding. */
    private const ROUNDING = 0.0005;

    //--------------------------------------------------
    public function __construct(
        protected VoucherRepositoryInterface $vouchers,
        protected PurchaseInvoiceRepositoryInterface $purchases,
        protected PostingRuleService $rules,
        protected SalesInvoiceService $sales,
    ) {}

    //--------------------------------------------------
    /** @return array<string, string> who this voucher can be for */
    public function types(VoucherType $type, int $entityId): array
    {
        $labels = LedgerParty::types();
        $types = array_filter([
            LedgerParty::STUDENT => $this->receivableAccountId($entityId) !== null,
            LedgerParty::SUPPLIER => $type === VoucherType::PAYMENT,
            LedgerParty::CUSTOMER => true,
        ]);

        return array_intersect_key($labels, $types);
    }

    //--------------------------------------------------
    /**
     * The party with their account and what is left on them. Null when there is no such party in the entity.
     * A customer is known by one of their sales invoices, so the id is the id of the invoice.
     *
     * @return array{party_name: string, account_id: ?int, cost_center_id: ?int, balance: float,
     *     documents: array<int, array>, refundable: ?float, refunded: ?float}|null
     */
    public function find(VoucherType $type, int $entityId, string $partyType, int $id): ?array
    {
        if ($partyType === LedgerParty::CUSTOMER) {
            return $type === VoucherType::RECEIPT ? $this->sales->customerOf($entityId, $id) : null;
        }

        $party = match ($partyType) {
            LedgerParty::STUDENT => $this->student($type, $entityId, $id),
            LedgerParty::SUPPLIER => $this->supplier($entityId, $id),
            default => null,
        };
        if (! $party) {
            return null;
        }

        return [...$party, 'cost_center_id' => $this->vouchers->lastCostCenterOf(LedgerParty::PARTNER_TYPES[$partyType], $id, $party['names'])];
    }

    //--------------------------------------------------
    /** @return array{results: array<int, array{id: int, text: string}>} */
    public function searchSalesInvoices(int $entityId, string $search): array
    {
        return $this->sales->searchOpen($entityId, $search);
    }

    //--------------------------------------------------
    public function salesInvoiceId(int $entityId, ?string $number): ?int
    {
        return $this->sales->idOfNumber($entityId, $number);
    }

    //--------------------------------------------------
    /** Whether posted receipts paid more than what a document charges. Checked after posting. */
    public function overpaidDocument(int $entityId, int $studentId, array $documents): ?string
    {
        $all = $this->documents($studentId, $this->vouchers->student($studentId)?->codes ?? [], $this->receivableAccountId($entityId))['documents'];

        return collect($documents)->first(fn (string $document) => isset($all[$document])
            && $all[$document]['due'] - $all[$document]['paid'] < -self::ROUNDING);
    }

    //--------------------------------------------------
    public function isSupplierAccount(int $accountId): bool
    {
        return in_array($accountId, once(fn () => $this->vouchers->entities()->map(fn ($entity) => $this->payableAccountId($entity->id))->all()), true);
    }

    //--------------------------------------------------
    /** The account the fees of the students are charged to, as the posting rules have it. */
    protected function receivableAccountId(int $entityId): ?int
    {
        return $this->rules->getRule($entityId, PostingRuleService::RULE_STUDENT_FEE_FULL)?->debit_account_id;
    }

    //--------------------------------------------------
    protected function payableAccountId(int $entityId): ?int
    {
        return $this->rules->getRule($entityId, PostingRuleService::RULE_SUPPLIER_PAYMENT)?->debit_account_id;
    }

    //--------------------------------------------------
    protected function student(VoucherType $type, int $entityId, int $id): ?array
    {
        $student = $this->vouchers->student($id);
        $accountId = $this->receivableAccountId($entityId);
        if (! $student || ! $accountId) {
            return null;
        }

        $books = $this->documents($id, $student->codes, $accountId);
        $isRefund = $type === VoucherType::PAYMENT;
        $refunded = $isRefund ? $this->vouchers->refundedTo($id, $student->codes) : null;

        return [
            'party_name' => $student->party_name,
            'names' => $student->codes,
            'account_id' => $accountId,
            'balance' => $books['balance'],
            'documents' => $isRefund ? [] : $this->open($books['documents'], $books['balance']),
            'refunded' => $refunded,
            'refundable' => $isRefund ? round(max(0, $books['received'] - $refunded), 3) : null,
        ];
    }

    //--------------------------------------------------
    protected function supplier(int $entityId, int $id): ?array
    {
        $supplier = $this->vouchers->supplier($entityId, $id);
        if (! $supplier) {
            return null;
        }

        $accountId = $this->payableAccountId($entityId);
        // What we owe is a credit
        $balance = $accountId ? -$this->vouchers->balanceOf(LedgerParty::PARTNER_TYPES[LedgerParty::SUPPLIER], $id, [$supplier->name], $accountId) + 0.0 : 0.0;

        return [
            'party_name' => $supplier->name,
            'names' => [$supplier->name],
            'account_id' => $accountId,
            'balance' => $balance,
            'documents' => $this->open($this->purchases->unpaidOf($entityId, $id)->map(fn ($invoice) => [
                'number' => $invoice->invoice_number,
                'label' => trim(__('Purchase Invoice') . ' ' . $invoice->supplier_invoice_number),
                'date' => $invoice->invoice_date->toDateString(),
                'due' => (float) $invoice->total_amount,
                'paid' => (float) $invoice->paid_amount,
            ])->all(), $balance),
            'refunded' => null,
            'refundable' => null,
        ];
    }

    //--------------------------------------------------
    /**
     * What is left of each document. Some of what was paid does not name its document (the receipts of the older
     * years, the credits, the payments of the old system): it settles the oldest ones first, so no more than the
     * balance in the books stays open.
     *
     * @return array<int, array>
     */
    protected function open(array $documents, float $balance): array
    {
        $left = array_map(fn (array $document) => max(0, $document['due'] - $document['paid']), $documents);
        $unnamed = max(0, array_sum($left) - max(0, $balance));
        $open = [];

        foreach ($documents as $key => $document) {
            $settled = min($left[$key], $unnamed);
            $unnamed -= $settled;
            $rest = round($left[$key] - $settled, 3);
            if ($rest > self::ROUNDING) {
                $open[] = [...$document, 'due' => round($document['due'], 3), 'paid' => round($document['paid'], 3), 'left' => $rest];
            }
        }

        return $open;
    }

    //--------------------------------------------------
    /**
     * Every fee document of a student in the books, oldest first.
     *
     * @return array{balance: float, received: float, documents: array<string, array>}
     */
    protected function documents(int $studentId, array $codes, ?int $accountId): array
    {
        $documents = [];
        $balance = $received = 0.0;
        $new = fn (string $number) => ['number' => $number, 'label' => $this->label($number), 'date' => null, 'due' => 0.0, 'paid' => 0.0];

        foreach ($accountId ? $this->vouchers->movementsOf($studentId, $codes, $accountId) : [] as $line) {
            $net = $line->debit - $line->credit;
            $balance += $net;
            if ($line->is_receipt || $line->is_reversal) {
                $received -= $net;
            }

            $paid = StudentFeeDocument::netPaid($line);
            foreach ($paid as $number => $amount) {
                $documents[$number] ??= $new($number);
                $documents[$number]['paid'] += $amount;
            }
            // What the line has without a document stays in the balance only
            if (! $paid && $line->reference && ! $line->is_receipt && ! $line->is_reversal) {
                $documents[$line->reference] ??= $new($line->reference);
                $documents[$line->reference]['due'] += $net;
                $documents[$line->reference]['date'] ??= $line->entry_date;
            }
        }

        return ['balance' => round($balance, 3) + 0.0, 'received' => round($received, 3), 'documents' => $documents];
    }

    //--------------------------------------------------
    protected function label(string $number): string
    {
        preg_match('/\d{4}-\d{4}/', $number, $year);

        return trim(StudentFeeDocument::type($number) . ' ' . ($year[0] ?? ''));
    }
}
