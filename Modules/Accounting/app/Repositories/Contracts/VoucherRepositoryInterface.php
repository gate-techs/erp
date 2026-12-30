<?php

namespace Modules\Accounting\Repositories\Contracts;

use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\Accounting\Enums\VoucherType;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\Entity;
use Modules\Accounting\Models\Journal;
use Modules\Accounting\Models\JournalEntry;
use Modules\Accounting\Models\PostingRule;
use Modules\Inventory\Models\Supplier;

/** Receipt and payment vouchers: the journal entries of these two types. */
interface VoucherRepositoryInterface
{
    public function transaction(Closure $work): mixed;

    public function page(VoucherType $type, array $filters, int $page): LengthAwarePaginator;

    /** @return array<string, array{count: int, amount: float}> money, settlements and drafts */
    public function totals(VoucherType $type, array $filters): array;

    public function find(VoucherType $type, int $id): JournalEntry;

    /** The voucher locked until the transaction ends, so it is not posted twice. */
    public function lock(VoucherType $type, int $id): JournalEntry;

    /** @return Collection<int, Entity> */
    public function entities(): Collection;

    /** @return Collection<int, Account> active accounts of the entity that hold money: cash, banks, platforms and custody */
    public function cashAccounts(int $entityId): Collection;

    /** @return Collection<int|string, string> id => name of the accounts used for money, for the filter of the list */
    public function moneyAccounts(?int $entityId): Collection;

    public function isMoneyAccount(Account $account): bool;

    /** @return Collection<int, Account> accounts an entry can use */
    public function postingAccounts(int $entityId): Collection;

    /** @return Collection<int, Account> */
    public function refundAccounts(int $entityId): Collection;

    /** @return Collection<int, PostingRule> account that collects => the rule that has its commission */
    public function commissionRules(int $entityId): Collection;

    public function journal(int $entityId, VoucherType $type): ?Journal;

    /** Whether the date is in an open fiscal year of the entity. */
    public function isInOpenYear(int $entityId, string $date): bool;

    /** @return Collection<int, object> id, code, name */
    public function searchStudents(string $search, int $limit): Collection;

    /** id, codes, name of the student and the name the books give them. */
    public function student(int $id): ?object;

    /** @return array<int, string[]> student id => the codes the books know them by */
    public function studentCodes(array $studentIds): array;

    /** @return array<string, string> code => name */
    public function studentNames(array $codes): array;

    /** @return Collection<int, Supplier> */
    public function suppliers(int $entityId): Collection;

    public function supplier(int $entityId, int $id): ?Supplier;

    /** Cost center of the last line of the party. The names are how the old books know them. */
    public function lastCostCenterOf(string $partnerType, int $partnerId, array $names): ?int;

    public function lastCostCenterId(int $entityId): ?int;

    /** Net of the party on one account (debit less credit), posted entries only. */
    public function balanceOf(string $partnerType, int $partnerId, array $names, int $accountId): float;

    /** What payment vouchers already paid to the student. */
    public function refundedTo(int $studentId, array $names): float;

    /** @return Collection<int, object> posted lines of a student on their receivable account, oldest first */
    public function movementsOf(int $studentId, array $codes, int $accountId): Collection;

    /**
     * @param string[] $codes codes of students in the books
     * @return array<string, int> code => student id
     */
    public function studentIds(array $codes): array;
}
