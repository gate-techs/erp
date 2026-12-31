<?php

namespace Modules\Accounting\Repositories\Contracts;

use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use Modules\Accounting\Models\Account;

/**
 * The ledger as one list of movements or grouped by entry, party or cost center.
 * Every method takes the filters of the ledger reports with from_date and to_date.
 */
interface LedgerReportRepositoryInterface
{
    //--------------------------------------------------
    /**
     * Opening balance (debit less credit), debit, credit and number of lines of the period.
     *
     * @return array{opening: float, debit: float, credit: float, count: int}
     */
    public function totals(array $filters): array;

    //--------------------------------------------------
    /**
     * One page of all the movements, with the balance after each one.
     *
     * @return array{lines: Collection, brought_forward: float}  brought_forward is the balance before the first line
     */
    public function movements(array $filters, float $opening, bool $isDebitNormal, int $page, int $perPage): array;

    //--------------------------------------------------
    /**
     * Every movement, read in batches as they are used, with the balance after each one.
     */
    public function eachMovement(array $filters, float $opening, bool $isDebitNormal): LazyCollection;

    //--------------------------------------------------
    /**
     * Movements found by the search, with their balance among all the movements.
     *
     * @return array{lines: Collection, totals: array{count: int, debit: float, credit: float, is_truncated: bool}}
     */
    public function searchMovements(array $filters, float $opening, bool $isDebitNormal): array;

    //--------------------------------------------------
    /**
     * Totals of the groups of the period.
     *
     * @param  string  $groupBy  entry, party or cost_center
     * @return array{groups: Collection, count: int}  each group: key, title, is_debit_normal, opening, debit, credit, count
     */
    public function groups(array $filters, string $groupBy, int $page, int $perPage): array;

    //--------------------------------------------------
    /**
     * Movements of these groups by the key of their group, with the balance of the group after each one.
     */
    public function movementsOfGroups(array $filters, string $groupBy, Collection $groups): Collection;

    //--------------------------------------------------
    /**
     * Groups that have lines the search found, each one with these lines.
     *
     * @return array{groups: Collection, movements: Collection, totals: array{count: int, debit: float, credit: float, is_truncated: bool}}
     */
    public function searchGroups(array $filters, string $groupBy): array;

    //--------------------------------------------------
    /**
     * Parties of the ledger, by name.
     *
     * @return Collection<int, array{key: string, type: string, name: string}>
     */
    public function parties(?string $type, string $search, ?int $entityId, int $page, int $perPage): Collection;

    //--------------------------------------------------
    public function partyName(string $key, ?int $entityId): ?string;

    //--------------------------------------------------
    /**
     * Key of the party of a line (see LedgerParty).
     */
    public function partyKey(object $line): string;

    //--------------------------------------------------
    /**
     * The name of a party as the reports show it: the books hold only the code of a student.
     */
    public function partyLabel(?string $partnerName): ?string;

    //--------------------------------------------------
    public function account(int $id): ?Account;
}
