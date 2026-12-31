<?php

namespace Modules\Accounting\Repositories\Contracts;

use Illuminate\Support\Collection;

/**
 * The students' receivable account in the posted entries: the source of every student report.
 *
 * Filters of every method: from_date, to_date, entity_id, cost_center_id, student
 * (a code such as S00111, or a part of the name).
 */
interface StudentLedgerRepositoryInterface
{
    /**
     * Codes of the receivable accounts the reports read.
     *
     * @return string[]
     */
    public function accountCodes(array $filters): array;

    //--------------------------------------------------
    /**
     * One row per student up to to_date: partner_name, cost_center_id (the latest one),
     * opening_debit, opening_credit, period_debit, period_credit, period_lines.
     */
    public function totalsByStudent(array $filters): Collection;

    //--------------------------------------------------
    /**
     * Debit less credit of the whole account up to to_date.
     */
    public function netBalance(array $filters): float;

    //--------------------------------------------------
    /**
     * Lines of these students up to to_date, oldest first.
     *
     * @param string[] $partnerNames
     */
    public function movementsOf(array $partnerNames, array $filters): Collection;

    //--------------------------------------------------
    /**
     * Credit lines of the period, each with the account that took the other side of its entry:
     * the largest debit (counter_account_id, counter_code), null when there is none.
     */
    public function creditsWithCounterAccount(array $filters): Collection;

    //--------------------------------------------------
    /**
     * @param int[] $accountIds
     * @return Collection<int, string> account id => name
     */
    public function accountNames(array $accountIds): Collection;

    //--------------------------------------------------
    /**
     * @param int[] $ids
     * @return Collection<int, string> cost center id => name
     */
    public function costCenterNames(array $ids): Collection;

    //--------------------------------------------------
    /**
     * The books hold only the code of a student.
     *
     * @param string[] $codes
     * @return Collection<string, object> code => {name, parent_id, parent}
     */
    public function students(array $codes): Collection;
}
