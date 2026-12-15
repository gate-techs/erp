<?php

namespace Modules\Accounting\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Enums\BankReconciliationItemType;
use Modules\Accounting\Enums\BankReconciliationStatus;
use Modules\Accounting\Models\BankReconciliation;
use Modules\Accounting\Models\CashAccount;
use Modules\Accounting\Repositories\Contracts\BankReconciliationRepositoryInterface;

class BankReconciliationService
{
    //--------------------------------------------------
    public function __construct(
        protected BankReconciliationRepositoryInterface $repository
    ) {}

    //--------------------------------------------------
    public function getDataTableQuery(array $filters = []): Builder
    {
        return $this->repository->getDataTableQuery($filters);
    }

    //--------------------------------------------------
    public function findById(int $id): ?BankReconciliation
    {
        return $this->repository->findById($id);
    }

    //--------------------------------------------------
    public function getWorkspaceData(int $cashAccountId, string $statementDate, float $statementBalance, ?int $reconciliationId = null): array
    {
        $cashAccount = CashAccount::with(['entity.translations', 'account.translations', 'journal.translations'])->findOrFail($cashAccountId);

        $bookBalance = $this->repository->calculateBookBalance($cashAccountId, $statementDate);
        $unreconciledLines = $this->repository->getUnreconciledLines($cashAccountId, $statementDate, $reconciliationId);

        $existingReconciliation = $reconciliationId ? $this->repository->findById($reconciliationId) : null;

        $clearedLineIds = [];
        $manualItems = [];

        if ($existingReconciliation) {
            foreach ($existingReconciliation->items as $item) {
                if ($item->journal_entry_line_id) {
                    $clearedLineIds[] = $item->journal_entry_line_id;
                } else {
                    $manualItems[] = $item;
                }
            }
        }

        return [
            'cashAccount'            => $cashAccount,
            'bookBalance'            => $bookBalance,
            'statementDate'          => $statementDate,
            'statementBalance'       => $statementBalance,
            'unreconciledLines'      => $unreconciledLines,
            'existingReconciliation' => $existingReconciliation,
            'clearedLineIds'         => $clearedLineIds,
            'manualItems'            => $manualItems,
        ];
    }

    //--------------------------------------------------
    public function saveReconciliation(array $data, bool $complete = false): BankReconciliation
    {
        $cashAccountId = (int) $data['cash_account_id'];
        $cashAccount = CashAccount::findOrFail($cashAccountId);
        $entityId = $cashAccount->entity_id;
        $statementDate = $data['statement_date'];
        $statementBalance = (float) $data['statement_balance'];
        $bookBalance = $this->repository->calculateBookBalance($cashAccountId, $statementDate);

        $items = $data['items'] ?? [];

        // Book lines being cleared vs. manual statement-only lines (bank charges,
        // interest...) that have no book line yet.
        $clearedLineIds = [];
        $manualNet = 0.0;

        foreach ($items as $item) {
            if (!empty($item['journal_entry_line_id'])) {
                $clearedLineIds[(int) $item['journal_entry_line_id']] = true;
                continue;
            }

            $manualNet += (float) ($item['debit'] ?? 0) - (float) ($item['credit'] ?? 0);
        }

        // Outstanding (not yet on the statement) book movements up to the statement date
        $bookLines = $this->repository->getBookLines($cashAccountId, $statementDate);
        $outstandingDebit = 0.0;   // deposits in transit
        $outstandingCredit = 0.0;  // cheques not presented yet

        foreach ($bookLines as $line) {
            if (isset($clearedLineIds[(int) $line->id])) {
                continue;
            }

            $outstandingDebit += (float) $line->debit;
            $outstandingCredit += (float) $line->credit;
        }

        // Expected statement balance = book balance - deposits in transit
        //                            + unpresented cheques + statement-only items
        $reconciledBalance = round($bookBalance + $outstandingCredit - $outstandingDebit + $manualNet, 4);
        $difference = round($statementBalance - $reconciledBalance, 4);

        if ($complete && abs($difference) > 0.0001) {
            throw ValidationException::withMessages([
                'difference' => __('Cannot complete bank reconciliation when difference is not zero. Current difference: ') . number_format($difference, 4),
            ]);
        }

        $userId = auth()->id();
        $reconciliationId = $data['id'] ?? null;

        if ($reconciliationId) {
            $reconciliation = $this->repository->findById($reconciliationId);
            if (!$reconciliation) {
                abort(404, __('Bank reconciliation not found.'));
            }

            if ($reconciliation->isCompleted()) {
                throw ValidationException::withMessages([
                    'status' => __('Completed bank reconciliations cannot be modified.'),
                ]);
            }

            $updateData = [
                'statement_date'     => $statementDate,
                'statement_balance'  => $statementBalance,
                'book_balance'       => $bookBalance,
                'reconciled_balance' => $reconciledBalance,
                'difference'         => $difference,
                'notes'              => $data['notes'] ?? null,
                'updated_by'         => $userId,
            ];

            $reconciliation = $this->repository->updateReconciliation($reconciliation, $updateData, $items);
        } else {
            $reconciliationNumber = $this->repository->getNextReconciliationNumber($entityId);

            $createData = [
                'entity_id'             => $entityId,
                'cash_account_id'       => $cashAccountId,
                'reconciliation_number' => $reconciliationNumber,
                'statement_date'        => $statementDate,
                'statement_balance'     => $statementBalance,
                'book_balance'          => $bookBalance,
                'reconciled_balance'    => $reconciledBalance,
                'difference'            => $difference,
                'status'                => BankReconciliationStatus::DRAFT,
                'notes'                 => $data['notes'] ?? null,
                'created_by'            => $userId,
                'updated_by'            => $userId,
            ];

            $reconciliation = $this->repository->createReconciliation($createData, $items);
        }

        if ($complete) {
            $reconciliation = $this->repository->completeReconciliation($reconciliation, $userId);
        }

        $this->notify(
            $complete ? __('إتمام تسوية بنكية') : __('حفظ تسوية بنكية'),
            $reconciliation,
            [
                'الرصيد الدفتري' => number_format($bookBalance, 3),
                'رصيد الكشف' => number_format($statementBalance, 3),
                'الفرق' => number_format($difference, 3),
            ]
        );

        return $reconciliation;
    }

    //--------------------------------------------------
    public function reopenReconciliation(int $id): BankReconciliation
    {
        $reconciliation = $this->repository->findById($id);

        if (!$reconciliation) {
            abort(404, __('Bank reconciliation not found.'));
        }

        $reopened = $this->repository->reopenReconciliation($reconciliation);

        $this->notify(__('إعادة فتح تسوية بنكية'), $reopened, ['رقم التسوية' => $reconciliation->reconciliation_number]);

        return $reopened;
    }

    //--------------------------------------------------
    public function deleteReconciliation(int $id): bool
    {
        $reconciliation = $this->repository->findById($id);

        if (!$reconciliation) {
            abort(404, __('Bank reconciliation not found.'));
        }

        if ($reconciliation->isCompleted()) {
            throw ValidationException::withMessages([
                'status' => __('Completed bank reconciliations cannot be deleted.'),
            ]);
        }

        $deleted = $this->repository->deleteReconciliation($reconciliation);

        $this->notify(__('حذف تسوية بنكية'), $reconciliation, ['رقم التسوية' => $reconciliation->reconciliation_number]);

        return $deleted;
    }

    //--------------------------------------------------
    /**
     * Email the accountant about a reconciliation action.
     */
    protected function notify(string $action, BankReconciliation $reconciliation, array $details = []): void
    {
        app(FinancialActionNotifier::class)->notify($action, [
            'module' => 'accounting',
            'entry_number' => $reconciliation->reconciliation_number,
            'entity_name' => $reconciliation->entity?->translate(app()->getLocale())?->name ?? $reconciliation->entity?->code,
            'action_date' => $reconciliation->statement_date?->format('Y-m-d'),
            'performed_by' => auth()->user()?->name ?? __('System'),
            'url' => route('accounting.bank-reconciliations.index'),
            'details' => $details,
        ]);
    }
}
