<?php

namespace Modules\Inventory\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Accounting\Services\EntityService;
use Modules\Accounting\Services\PostingRuleService;
use Modules\Inventory\Services\OldSalesInvoicesService;

/** The sales invoices of the old books, and the accounts of the new sales and stock documents when they are still empty. Safe to run again. */
class SalesInvoicesFromEntriesSeeder extends Seeder
{
    public function run(OldSalesInvoicesService $invoices, PostingRuleService $rules, EntityService $entities): void
    {
        foreach ($entities->getAllEntities() as $entity) {
            $rules->fillEmptySides($entity->id, [
                PostingRuleService::RULE_SALES_INVOICE,
                PostingRuleService::RULE_SALES_INVOICE_COST,
                PostingRuleService::RULE_STOCK_ISSUE,
                PostingRuleService::RULE_STOCK_TRANSFER,
                PostingRuleService::RULE_STOCK_SHORTAGE,
                PostingRuleService::RULE_STOCK_SURPLUS,
                PostingRuleService::RULE_STOCK_OPENING,
            ]);
        }

        $done = $invoices->import();
        $this->command?->info("Sales invoices: {$done['invoices']}. Receipts linked to them: {$done['receipts']}. Receipts of unknown invoices: {$done['unmatched']}.");
    }
}
