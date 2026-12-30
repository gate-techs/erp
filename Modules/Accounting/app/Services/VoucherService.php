<?php

namespace Modules\Accounting\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Enums\JournalEntryStatus;
use Modules\Accounting\Enums\VoucherType;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\JournalEntry;
use Modules\Accounting\Models\JournalEntryLine;
use Modules\Accounting\Repositories\Contracts\JournalEntryRepositoryInterface;
use Modules\Accounting\Repositories\Contracts\VoucherRepositoryInterface;
use Modules\Accounting\Support\LedgerParty;
use Modules\Accounting\Support\StudentFeeDocument;
use Modules\Accounting\Support\VoucherText;

/**
 * Receipt and payment vouchers. A voucher is a journal entry of its type or, in the old books, of its journal, so
 * all of them are here with the ones written on these screens.
 */
class VoucherService
{
    private const PER_PAGE = 50;

    private const ROUNDING = 0.0005;

    //--------------------------------------------------
    public function __construct(
        protected VoucherRepositoryInterface $vouchers,
        protected VoucherPartyService $parties,
        protected VoucherSettlementService $settlement,
        protected JournalEntryService $entries,
        protected JournalEntryRepositoryInterface $entryRepository,
    ) {}

    //--------------------------------------------------
    /** @return array<string, mixed> one page of vouchers, with the totals of all of them */
    public function list(VoucherType $type, array $input, int $page): array
    {
        $filters = $this->filters($input);
        $rows = $this->vouchers->page($type, $filters, $page);

        $names = $this->vouchers->studentNames($rows->getCollection()->flatMap->lines->pluck('partner_name')->all());

        return [
            'type' => $type,
            'filters' => $filters,
            'rows' => $rows->through(fn (JournalEntry $entry) => $this->details($type, $entry, $names)),
            'totals' => $this->vouchers->totals($type, $filters),
        ];
    }

    //--------------------------------------------------
    /** @return array<string, array<int|string, string>> */
    public function filterOptions(?int $entityId): array
    {
        return [
            'moneyAccounts' => $this->vouchers->moneyAccounts($entityId),
            'kinds' => ['money' => __('Real money'), 'settlement' => __('Settlement without money')],
            'statuses' => ['draft' => __('Draft'), 'posted' => __('Posted'), 'reversed' => __('Reversed')],
        ];
    }

    //--------------------------------------------------
    /** @return array{entry: JournalEntry, voucher: array<string, mixed>} */
    public function show(VoucherType $type, int $id): array
    {
        $entry = $this->vouchers->find($type, $id);

        return ['type' => $type, 'entry' => $entry, 'voucher' => $this->details($type, $entry, $this->vouchers->studentNames($entry->lines->pluck('partner_name')->all()))];
    }

    //--------------------------------------------------
    /**
     * What the form needs: the lists of the entity, and what the voucher has.
     *
     * @param array{entity_id?: int|string|null, student_id?: int|string|null, sales_invoice_id?: int|string|null} $input
     */
    public function form(VoucherType $type, array $input, ?JournalEntry $entry = null): array
    {
        $entities = $this->vouchers->entities();
        $entity = $entities->firstWhere('id', (int) ($entry?->entity_id ?? $input['entity_id'] ?? 0)) ?? $entities->first();
        $types = $entity ? $this->parties->types($type, $entity->id) : [];
        $student = ! empty($input['student_id']) && isset($types[LedgerParty::STUDENT]) ? $this->vouchers->student((int) $input['student_id']) : null;

        $invoiceId = $entity && $type === VoucherType::RECEIPT ? (int) ($input['sales_invoice_id'] ?? 0) : 0;
        $customer = $invoiceId ? $this->parties->find($type, $entity->id, LedgerParty::CUSTOMER, $invoiceId) : null;

        $cashAccounts = $entity ? $this->vouchers->cashAccounts($entity->id) : collect();

        return [
            'type' => $type,
            'entry' => $entry,
            'entities' => $entities,
            'entity' => $entity,
            'partyTypes' => $types,
            'cashAccounts' => $cashAccounts,
            'commissions' => $entity && $type === VoucherType::RECEIPT ? $this->commissions($entity->id, $cashAccounts) : [],
            'accounts' => $entity ? $this->vouchers->postingAccounts($entity->id) : collect(),
            'refundAccounts' => $entity && $type === VoucherType::PAYMENT ? $this->vouchers->refundAccounts($entity->id) : collect(),
            'suppliers' => $entity && isset($types[LedgerParty::SUPPLIER]) ? $this->vouchers->suppliers($entity->id) : collect(),
            'values' => $entry ? $this->values($type, $entry) : [
                'party_type' => match (true) {
                    $customer !== null => LedgerParty::CUSTOMER,
                    $student !== null => LedgerParty::STUDENT,
                    default => array_key_first($types),
                },
                'party_id' => $student?->id,
                'party_name' => $customer['party_name'] ?? $student?->name,
                'sales_invoice_id' => $customer ? $invoiceId : null,
                'entry_date' => today()->toDateString(),
                // The invoice it was opened from is first
                'lines' => array_map(fn (array $document) => ['document' => $document['number'], 'amount' => $document['left']], array_slice($customer['documents'] ?? [], 0, 1)),
            ],
        ];
    }

    //--------------------------------------------------
    /** @return array<int, array{type: string, value: float, account_id: int}> cash account => what it takes of a receipt, as the posting rules have it */
    protected function commissions(int $entityId, Collection $cashAccounts): array
    {
        $rules = $this->vouchers->commissionRules($entityId);

        return $cashAccounts->filter(fn (Account $cash) => $rules->has($cash->id))
            ->mapWithKeys(fn (Account $cash) => [$cash->id => [
                'type' => $rules[$cash->id]->commission_type,
                'value' => $rules[$cash->id]->commission_value,
                'account_id' => $rules[$cash->id]->commission_account_id,
            ]])->all();
    }

    //--------------------------------------------------
    public function party(VoucherType $type, int $entityId, string $partyType, int $id): ?array
    {
        return $this->parties->find($type, $entityId, $partyType, $id);
    }

    //--------------------------------------------------
    /** @return array{results: array<int, array{id: int, text: string, name: string}>} */
    public function searchStudents(string $search): array
    {
        return ['results' => $this->vouchers->searchStudents($search, 30)
            ->map(fn (object $student) => ['id' => $student->id, 'text' => trim("{$student->name} ({$student->code})"), 'name' => $student->name])
            ->all()];
    }

    //--------------------------------------------------
    /** @return array{results: array<int, array{id: int, text: string}>} sales invoices with something left */
    public function searchSalesInvoices(int $entityId, string $search): array
    {
        return $this->parties->searchSalesInvoices($entityId, $search);
    }

    //--------------------------------------------------
    /** The draft that can still be changed, or null. */
    public function draft(VoucherType $type, int $id): ?JournalEntry
    {
        $entry = $this->vouchers->find($type, $id);

        return $entry->canBeEdited() && VoucherSettlementService::isVoucher($entry) ? $entry : null;
    }

    //--------------------------------------------------
    public function save(VoucherType $type, array $data, ?int $id, int $userId): JournalEntry
    {
        return $this->vouchers->transaction(function () use ($type, $data, $id, $userId) {
            $entry = $id ? $this->lockedDraft($type, $id) : null;
            $entityId = $entry?->entity_id ?? (int) $data['entity_id'];
            $journal = $this->vouchers->journal($entityId, $type);

            if (! $journal) {
                $this->refuse('entity_id', __('This entity has no active journal for the vouchers.'));
            }
            if (! $this->vouchers->isInOpenYear($entityId, $data['entry_date'])) {
                $this->refuse('entry_date', __('The date is not in an open fiscal year.'));
            }

            $number = $entry?->entry_number ?? $this->entryRepository->generateNextEntryNumber($entityId, $journal->id, $data['entry_date']);
            [$lines, $narration] = $this->lines($type, $entityId, $data);
            $attributes = [
                'entity_id' => $entityId,
                'journal_id' => $entry?->journal_id ?? $journal->id,
                'entry_date' => $data['entry_date'],
                'accounting_date' => $data['entry_date'],
                // Never empty: the payment on the fees screen is matched to its entry by it
                'reference' => $data['reference'] ?: $number,
                'entry_type' => $type->entryType()->value,
                'narration' => $narration,
            ];

            return $entry
                ? $this->entries->update($entry->id, $attributes, $lines, $userId)
                : $this->entries->create([...$attributes, 'entry_number' => $number, 'source_reference' => VoucherSettlementService::SOURCE . Str::ulid()], $lines, $userId);
        });
    }

    //--------------------------------------------------
    /** @return float what was received for school fees and has no open installment on the fees screen */
    public function post(VoucherType $type, int $id, int $userId): float
    {
        $this->vouchers->transaction(function () use ($type, $id, $userId) {
            $entry = $this->lockedDraft($type, $id);

            // Another refund may have been posted since this one was written
            $student = $type === VoucherType::PAYMENT ? $this->partyLine($type, $entry) : null;
            if ($student?->partner_type === LedgerParty::PARTNER_TYPES[LedgerParty::STUDENT]) {
                $this->checkRefund((float) $entry->total_debit, $this->parties->find($type, $entry->entity_id, LedgerParty::STUDENT, $student->partner_id));
            }

            $this->entries->post($entry->id, $userId);
        });

        return $this->settlement->notOnFees();
    }

    //--------------------------------------------------
    public function delete(VoucherType $type, int $id): void
    {
        $this->vouchers->transaction(fn () => $this->entries->delete($this->lockedDraft($type, $id)->id));
    }

    //--------------------------------------------------
    public function reverse(VoucherType $type, int $id, string $date, string $reason, int $userId): JournalEntry
    {
        return $this->vouchers->transaction(function () use ($type, $id, $date, $reason, $userId) {
            $entry = $this->vouchers->lock($type, $id);

            if ($date < $entry->entry_date->toDateString()) {
                $this->refuse('entry_date', __('The date is before the date of the voucher.'));
            }
            if (! $this->vouchers->isInOpenYear($entry->entity_id, $date)) {
                $this->refuse('entry_date', __('The date is not in an open fiscal year.'));
            }

            return $this->entries->reverse($entry->id, ['entry_date' => $date, 'reason' => $reason], $userId);
        });
    }

    //--------------------------------------------------
    protected function lockedDraft(VoucherType $type, int $id): JournalEntry
    {
        $entry = $this->vouchers->lock($type, $id);

        if (! $entry->canBeEdited() || ! VoucherSettlementService::isVoucher($entry)) {
            $this->refuse('voucher', __('Only a draft voucher can be changed.'));
        }

        return $entry;
    }

    //--------------------------------------------------
    /** @return array{0: array<int, array>, 1: string} lines of the entry and its narration */
    protected function lines(VoucherType $type, int $entityId, array $data): array
    {
        $partyType = $data['party_type'];
        if (! isset($this->parties->types($type, $entityId)[$partyType])) {
            $this->refuse('party_type', __('Choose who the voucher is for.'));
        }

        $cash = $this->vouchers->cashAccounts($entityId)->firstWhere('id', (int) $data['cash_account_id']);
        if (! $cash) {
            $this->refuse('cash_account_id', __('Choose the cash or bank account.'));
        }

        $isOther = $partyType === LedgerParty::CUSTOMER;
        $salesInvoiceId = $isOther && $type === VoucherType::RECEIPT ? (int) $data['sales_invoice_id'] : 0;
        $party = $isOther && ! $salesInvoiceId
            ? ['party_name' => trim((string) $data['party_name']), 'account_id' => null, 'cost_center_id' => null, 'documents' => []]
            : $this->parties->find($type, $entityId, $partyType, $salesInvoiceId ?: (int) $data['party_id']);
        if (! $party || $party['party_name'] === '') {
            $this->refuse($isOther ? 'party_name' : 'party_id', __('Choose who the voucher is for.'));
        }

        $isRefund = $partyType === LedgerParty::STUDENT && $type === VoucherType::PAYMENT;
        $accountId = ($isOther && ! $salesInvoiceId) || $isRefund ? $this->chosenAccount($entityId, (int) ($data['account_id'] ?? 0), $cash->id, $isRefund ? $party : null) : $party['account_id'];
        if (! $accountId) {
            $this->refuse('party_id', __('The account of the suppliers is not set in the posting rules.'));
        }

        $paid = $this->amounts($data['lines'], $party['documents']);
        $total = round(array_sum($paid), 3);
        if ($total <= 0) {
            $this->refuse('lines', __('Enter the amount.'));
        }
        if ($salesInvoiceId && isset($paid[''])) {
            $this->refuse('lines', __('The amount is more than what is left of the invoices.'));
        }
        if ($isRefund) {
            $this->checkRefund($total, $party);
        }

        $currency = $this->vouchers->entities()->firstWhere('id', $entityId)?->currency ?? 'KWD';
        $texts = [];
        foreach ($paid as $document => $amount) {
            $texts[$document] = match (true) {
                $document === '' => VoucherText::onAccount($amount, $currency, $party['party_name']),
                $partyType === LedgerParty::SUPPLIER => VoucherText::invoice($amount, $currency, $document),
                $isOther => VoucherText::salesInvoice($amount, $currency, $document),
                default => VoucherText::fees($amount, $currency, $document),
            };
        }
        $narration = VoucherText::narration($type === VoucherType::RECEIPT, $total, $currency, $party['party_name'],
            $data['reference'], $data['entry_date'], array_values($texts), $data['notes']);

        $place = [
            'cost_center_id' => $data['cost_center_id'] ?: ($party['cost_center_id'] ?? $this->vouchers->lastCostCenterId($entityId)),
        ];
        $commission = $type === VoucherType::RECEIPT ? $this->commission($entityId, $data, $total, [$cash->id, $accountId]) : null;
        $money = [[...$place, 'account_id' => $cash->id, 'description' => $narration, $type->moneySide() => round($total - ($commission['amount'] ?? 0), 3)]];
        if ($commission) {
            $money[] = [
                ...$place,
                'account_id' => $commission['account_id'],
                'description' => VoucherText::commission($commission['amount'], $currency, $party['party_name']),
                $type->moneySide() => $commission['amount'],
            ];
        }
        $partyLines = array_map(fn (float $amount, string $text) => [
            ...$place,
            'account_id' => $accountId,
            'partner_id' => $isOther ? null : (int) $data['party_id'],
            'partner_type' => LedgerParty::PARTNER_TYPES[$partyType],
            'partner_name' => $party['party_name'],
            'description' => $text,
            $type->partySide() => $amount,
        ], $paid, $texts);

        return [$type === VoucherType::RECEIPT ? [...$money, ...$partyLines] : [...$partyLines, ...$money], $narration];
    }

    //--------------------------------------------------
    /**
     * What the collection platform keeps of a receipt. The party is paid the whole amount.
     *
     * @param  int[]  $usedAccountIds
     * @return array{amount: float, account_id: int}|null
     */
    protected function commission(int $entityId, array $data, float $total, array $usedAccountIds): ?array
    {
        $amount = round((float) $data['commission_amount'], 3);
        if ($amount <= 0) {
            return null;
        }
        if ($amount >= $total) {
            $this->refuse('commission_amount', __('The commission must be less than the amount received.'));
        }

        $accountId = (int) $data['commission_account_id'];
        if (in_array($accountId, $usedAccountIds, true) || ! $this->vouchers->postingAccounts($entityId)->contains('id', $accountId)) {
            $this->refuse('commission_account_id', __('Choose the account of the commission.'));
        }

        return ['amount' => $amount, 'account_id' => $accountId];
    }

    //--------------------------------------------------
    /** The account chosen on the form, for who has no account of their own here. */
    protected function chosenAccount(int $entityId, int $accountId, int $cashAccountId, ?array $refundTo): int
    {
        $allowed = $refundTo
            ? $this->vouchers->refundAccounts($entityId)->pluck('id')->push($refundTo['account_id'])
            : $this->vouchers->postingAccounts($entityId)->pluck('id');

        if (! $allowed->contains($accountId) || $accountId === $cashAccountId) {
            $this->refuse('account_id', __('Choose the account of the voucher.'));
        }

        return $accountId;
    }

    //--------------------------------------------------
    /**
     * @param  array<int, array{document?: ?string, amount?: float|string|null}>  $lines
     * @return array<string, float> document => amount; "" is what goes on the account of the party
     */
    protected function amounts(array $lines, array $documents): array
    {
        $left = array_column($documents, 'left', 'number');
        $paid = [];

        foreach ($lines as $line) {
            $document = (string) ($line['document'] ?? '');
            $amount = round((float) ($line['amount'] ?? 0), 3);
            if ($amount <= 0) {
                continue;
            }

            $paid[$document] = round(($paid[$document] ?? 0.0) + $amount, 3);
            if ($document !== '' && $paid[$document] > ($left[$document] ?? 0.0) + self::ROUNDING) {
                $this->refuse('lines', __('The amount for :document is more than what is left of it.', ['document' => $document]));
            }
        }

        return $paid;
    }

    //--------------------------------------------------
    protected function checkRefund(float $amount, ?array $student): void
    {
        if ($amount > ($student['refundable'] ?? 0.0) + self::ROUNDING) {
            $this->refuse('lines', __('The refund is more than what was received from the student (:amount).', ['amount' => number_format($student['refundable'] ?? 0, 3)]));
        }
    }

    //--------------------------------------------------
    /** @return array<string, mixed> what the form shows of a draft */
    protected function values(VoucherType $type, JournalEntry $entry): array
    {
        $line = $this->partyLine($type, $entry);
        $moneyLine = $this->moneyLine($type, $entry);
        $commission = $this->commissionLine($entry);

        return [
            'party_type' => array_search($line?->partner_type, LedgerParty::PARTNER_TYPES, true) ?: LedgerParty::CUSTOMER,
            'party_id' => $line?->partner_id,
            'party_name' => $this->partyName($line, $this->vouchers->studentNames([$line?->partner_name])),
            'sales_invoice_id' => $this->parties->salesInvoiceId($entry->entity_id, VoucherText::salesInvoiceOf($line?->description)),
            'entry_date' => $entry->entry_date->toDateString(),
            'cash_account_id' => $moneyLine?->account_id,
            'account_id' => $line?->account_id,
            'commission_amount' => $commission ? (float) $commission->debit : null,
            'commission_account_id' => $commission?->account_id,
            'cost_center_id' => $line?->cost_center_id,
            'reference' => $entry->reference === $entry->entry_number ? null : $entry->reference,
            'notes' => VoucherText::notesOf($entry->narration),
            'lines' => $this->partyLines($type, $entry)->map(fn (JournalEntryLine $own) => [
                'document' => VoucherText::documentOf($own->description),
                'amount' => (float) $own->{$type->partySide()},
            ])->all(),
        ];
    }

    //--------------------------------------------------
    /**
     * @param array<string, string> $names code => name of the students
     * @return array<string, mixed> a voucher as the list, its page and its printed copy show it
     */
    protected function details(VoucherType $type, JournalEntry $entry, array $names): array
    {
        $line = $this->partyLine($type, $entry);
        $moneyLine = $this->moneyLine($type, $entry);
        $isReversed = $entry->reversalEntry->isNotEmpty();
        $documents = $this->partyLines($type, $entry)->map(fn (JournalEntryLine $own) => [
            'number' => $document = VoucherText::documentOf($own->description) ?? (VoucherText::isOnAccount($own->description) ? null : VoucherText::documentOf($entry->narration)),
            'label' => $document ? $this->documentLabel($document, VoucherText::invoiceOf($own->description) !== null) : ($own->partner_name ? __('On account') : Str::limit((string) ($own->description ?: $entry->narration), 150)),
            'amount' => (float) $own->{$type->partySide()},
        ])->values();

        return [
            'id' => $entry->id,
            'number' => $entry->entry_number,
            'date' => $entry->entry_date->toDateString(),
            'party' => $this->partyName($line, $names) ?? '—',
            'party_type' => $line?->partner_name ? LedgerParty::types()[$this->partyTypeOf($line)] : null,
            'cost_center' => $line?->costCenter?->name,
            'money_account' => $moneyLine?->account?->name,
            'is_settlement' => $moneyLine?->account && ! $this->vouchers->isMoneyAccount($moneyLine->account),
            'documents' => $documents,
            'purpose' => $documents->pluck('label')->unique()->implode('، '),
            'amount' => (float) $entry->total_debit,
            'commission' => (float) $this->commissionLine($entry)?->debit,
            'currency' => $entry->currency,
            'reference' => $entry->reference === $entry->entry_number ? null : $entry->reference,
            'notes' => VoucherText::notesOf($entry->narration),
            'status' => $isReversed ? 'reversed' : $entry->status->value,
            'status_name' => $isReversed ? __('Reversed') : $entry->status->label(),
            'is_draft' => $entry->status === JournalEntryStatus::DRAFT && VoucherSettlementService::isVoucher($entry),
            'can_be_reversed' => $entry->isPosted() && ! $isReversed,
            'created_by' => $entry->creator?->name,
            'posted_by' => $entry->postedBy?->name,
        ];
    }

    //--------------------------------------------------
    /** The lines of the old books have only a code or a name. */
    protected function partyTypeOf(JournalEntryLine $line): string
    {
        return array_search($line->partner_type, LedgerParty::PARTNER_TYPES, true) ?: match (true) {
            LedgerParty::isStudentCode($line->partner_name) => LedgerParty::STUDENT,
            $this->parties->isSupplierAccount($line->account_id) => LedgerParty::SUPPLIER,
            default => LedgerParty::CUSTOMER,
        };
    }

    //--------------------------------------------------
    protected function partyName(?JournalEntryLine $line, array $names): ?string
    {
        $name = $line?->partner_name;

        return isset($names[$name]) ? "{$names[$name]} ({$name})" : $name;
    }

    //--------------------------------------------------
    protected function documentLabel(string $document, bool $isInvoice): string
    {
        // Not the number of an invoice: ACC-SINV-2025-00950
        preg_match('/\d{4}-\d{4}(?!\d)/', $document, $year);

        return $isInvoice ? __('Purchase Invoice') . " {$document}" : trim(StudentFeeDocument::type($document) . ' ' . ($year[0] ?? ''));
    }

    //--------------------------------------------------
    protected function partyLines(VoucherType $type, JournalEntry $entry)
    {
        $own = $entry->lines->filter(fn (JournalEntryLine $line) => (float) $line->{$type->partySide()} > 0);
        $named = $own->whereNotNull('partner_name');

        return $named->isNotEmpty() ? $named : $own;
    }

    //--------------------------------------------------
    protected function partyLine(VoucherType $type, JournalEntry $entry): ?JournalEntryLine
    {
        return $this->partyLines($type, $entry)->first();
    }

    //--------------------------------------------------
    /** The commission written on the voucher screen. */
    protected function commissionLine(JournalEntry $entry): ?JournalEntryLine
    {
        return $entry->lines->first(fn (JournalEntryLine $line) => VoucherText::isCommission($line->description));
    }

    //--------------------------------------------------
    /** The largest line of the money side; the others are commissions. */
    protected function moneyLine(VoucherType $type, JournalEntry $entry): ?JournalEntryLine
    {
        return $entry->lines->reject(fn (JournalEntryLine $line) => VoucherText::isCommission($line->description))->sortByDesc(fn (JournalEntryLine $line) => (float) $line->{$type->moneySide()})->first();
    }

    //--------------------------------------------------
    protected function filters(array $input): array
    {
        $oneOf = fn (string $key, array $values) => in_array($input[$key] ?? null, $values, true) ? $input[$key] : null;
        $id = fn (string $key) => ! empty($input[$key]) ? (int) $input[$key] : null;
        $date = fn (string $key) => ! empty($input[$key]) ? Carbon::parse($input[$key])->toDateString() : null;

        return [
            'entity_id' => $id('entity_id'),
            'from_date' => $date('from_date'),
            'to_date' => $date('to_date'),
            'cost_center_id' => $id('cost_center_id'),
            'money_account_id' => $id('money_account_id'),
            'kind' => $oneOf('kind', ['money', 'settlement']),
            'status' => $oneOf('status', ['draft', 'posted', 'reversed']),
            'search' => trim((string) ($input['search'] ?? '')),
            'per_page' => self::PER_PAGE,
        ];
    }

    //--------------------------------------------------
    protected function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }
}
