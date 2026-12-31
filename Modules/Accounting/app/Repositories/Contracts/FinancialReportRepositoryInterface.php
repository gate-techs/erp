<?php

namespace Modules\Accounting\Repositories\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

interface FinancialReportRepositoryInterface
{
    /**
     * Get General Ledger data with initial balances, movements, and ending balances.
     */
    public function getGeneralLedgerData(array $filters = []): array;

    //--------------------------------------------------

    /**
     * Get Trial Balance data (initial, period movements, ending balances).
     */
    public function getTrialBalanceData(array $filters = []): array;

    //--------------------------------------------------

    /**
     * Get Cash Flow Statement data (operating, investing, financing, net change).
     */
    public function getCashFlowData(array $filters = []): array;

    //--------------------------------------------------

    /**
     * Get Cost Center Performance Report data (revenues, expenses, net profit per center).
     */
    public function getCostCenterReportData(array $filters = []): array;

    //--------------------------------------------------

    /**
     * Journal Book totals, per journal and for the whole book, without its entries.
     */
    public function getJournalBookData(array $filters = []): array;

    //--------------------------------------------------

    /**
     * One page of the Journal Book: its entries with their lines, journal after journal.
     * The total is the entries count of getJournalBookData().
     */
    public function paginateJournalBookEntries(array $filters, int $perPage, int $total): LengthAwarePaginator;

    //--------------------------------------------------

    /**
     * Every entry of one journal of the book with its lines, read in batches as they are used.
     */
    public function journalBookEntries(array $filters, ?int $journalId): LazyCollection;

    //--------------------------------------------------

    /**
     * Accounts behind one figure of a report: asset, liability, income, expense, profit, cash, receivable, payable, investing or financing.
     *
     * @return int[]
     */
    public function accountIdsOfSet(string $set, ?int $entityId = null): array;
}
