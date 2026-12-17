<?php

namespace Modules\Accounting\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Models\JournalEntryLine;
use Modules\Accounting\Models\PaymentMatching;
use Modules\Accounting\Repositories\Contracts\PaymentMatchingRepositoryInterface;

class PaymentMatchingService
{
    //--------------------------------------------------
    public function __construct(
        protected PaymentMatchingRepositoryInterface $repository
    ) {}

    //--------------------------------------------------
    public function getDataTableQuery(array $filters = []): Builder
    {
        return $this->repository->getDataTableQuery($filters);
    }

    //--------------------------------------------------
    public function getUnmatchedLines(int $entityId, ?int $accountId = null, ?int $partnerId = null): array
    {
        $debitLines = $this->repository->getUnmatchedDebitLines($entityId, $accountId, $partnerId);
        $creditLines = $this->repository->getUnmatchedCreditLines($entityId, $accountId, $partnerId);

        return [
            'debitLines'  => $debitLines,
            'creditLines' => $creditLines,
        ];
    }

    //--------------------------------------------------
    public function match(int $entityId, int $debitLineId, int $creditLineId, float $amount, ?string $notes = null): PaymentMatching
    {
        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'amount' => __('Matched amount must be greater than zero.'),
            ]);
        }

        $debitLine = JournalEntryLine::findOrFail($debitLineId);
        $creditLine = JournalEntryLine::findOrFail($creditLineId);

        // A debit movement can only be settled against a credit movement of the same
        // accounting entity (and never against itself).
        if ($debitLine->id === $creditLine->id) {
            throw ValidationException::withMessages([
                'credit_line_id' => __('A line cannot be matched against itself.'),
            ]);
        }

        if ((float) $debitLine->debit <= 0) {
            throw ValidationException::withMessages([
                'debit_line_id' => __('The selected debit line has no debit amount to settle.'),
            ]);
        }

        if ((float) $creditLine->credit <= 0) {
            throw ValidationException::withMessages([
                'credit_line_id' => __('The selected credit line has no credit amount to settle.'),
            ]);
        }

        $debitEntity = $debitLine->journalEntry?->entity_id;
        $creditEntity = $creditLine->journalEntry?->entity_id;

        if ($debitEntity !== $entityId || $creditEntity !== $entityId) {
            throw ValidationException::withMessages([
                'entity_id' => __('Both lines must belong to the selected accounting entity.'),
            ]);
        }

        // Check remaining debit
        $matchedDebit = (float) PaymentMatching::where('debit_line_id', $debitLineId)->sum('matched_amount');
        $remainingDebit = round((float) $debitLine->debit - $matchedDebit, 4);

        if ($amount > ($remainingDebit + 0.0001)) {
            throw ValidationException::withMessages([
                'amount' => __('Matched amount exceeds remaining debit amount of: ') . number_format($remainingDebit, 4),
            ]);
        }

        // Check remaining credit
        $matchedCredit = (float) PaymentMatching::where('credit_line_id', $creditLineId)->sum('matched_amount');
        $remainingCredit = round((float) $creditLine->credit - $matchedCredit, 4);

        if ($amount > ($remainingCredit + 0.0001)) {
            throw ValidationException::withMessages([
                'amount' => __('Matched amount exceeds remaining credit amount of: ') . number_format($remainingCredit, 4),
            ]);
        }

        $matching = $this->repository->matchLines($entityId, $debitLineId, $creditLineId, $amount, $notes, auth()->id());

        app(FinancialActionNotifier::class)->notify(__('مطابقة دفعة مالية'), [
            'module' => 'accounting',
            'entry_number' => $debitLine->journalEntry?->entry_number,
            'amount' => number_format($amount, 3),
            'action_date' => now()->format('Y-m-d'),
            'performed_by' => auth()->user()?->name ?? __('System'),
            'url' => route('accounting.payment-matchings.index'),
            'details' => array_filter([
                'ملاحظات' => $notes,
                'حساب المدين' => $debitLine->account?->code,
                'حساب الدائن' => $creditLine->account?->code,
            ]),
        ]);

        return $matching;
    }

    //--------------------------------------------------
    public function unmatch(int $matchingId): bool
    {
        $matching = PaymentMatching::find($matchingId);
        $deleted = $this->repository->unmatch($matchingId);

        if ($deleted && $matching) {
            app(FinancialActionNotifier::class)->notify(__('إلغاء مطابقة دفعة مالية'), [
                'module' => 'accounting',
                'amount' => number_format((float) $matching->matched_amount, 3),
                'action_date' => now()->format('Y-m-d'),
                'performed_by' => auth()->user()?->name ?? __('System'),
                'url' => route('accounting.payment-matchings.index'),
            ]);
        }

        return $deleted;
    }
}
