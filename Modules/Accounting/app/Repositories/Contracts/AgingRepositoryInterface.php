<?php

namespace Modules\Accounting\Repositories\Contracts;

use Illuminate\Support\Collection;

/**
 * What the parties owe and are owed, read from the posted journal entries.
 * A side is "receivable" or "payable"; its accounts are in config accounting.aging.
 */
interface AgingRepositoryInterface
{
    /**
     * Posting accounts of the side with their balance: id, parent_id, code, name, balance.
     */
    public function accounts(string $side, ?int $entityId, ?int $costCenterId, string $asOf): Collection;

    /**
     * Every party with a balance: party_type, partner_name, balance, and what was
     * charged to it in each of the periods as period_0, period_1...
     *
     * @param  int[]  $accountIds
     * @param  array<int, ?string>  $periodStarts  first due day of each period, the latest period first; null starts with the books
     */
    public function parties(string $side, array $accountIds, ?int $costCenterId, string $asOf, array $periodStarts): Collection;

    /**
     * What suppliers charged us, the latest due first: party_type, partner_name, entry_id, entry_number, entry_date,
     * due_date, invoice_id, invoice_number, amount.
     *
     * @param  int[]  $accountIds
     * @param  string[]  $names
     */
    public function supplierCharges(array $accountIds, array $names, ?int $costCenterId, string $asOf): Collection;

    /**
     * @param  string[]  $names
     * @return Collection<string, string>  code by name
     */
    public function supplierCodes(array $names): Collection;
}
