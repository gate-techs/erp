<?php

namespace Modules\Inventory\Services;

use Modules\Accounting\Support\LedgerLink;
use Modules\Inventory\Models\StockDocument;
use Modules\Inventory\Repositories\Contracts\StockRepositoryInterface;

/** Everything that entered or left the stock, for the item card. */
class StockCardService
{
    public function __construct(
        protected StockRepositoryInterface $stock
    ) {}

    //------------------------------------------
    /** @return array<int, float> recorded stock by item id */
    public function recordedStock(array $filters): array
    {
        return $this->stock->recordedStock($filters);
    }

    //------------------------------------------
    /**
     * Movements up to a date by item id, oldest first.
     *
     * The purchases of the old books are here too, though they never changed the stock of this
     * system. The opening count of a warehouse takes them out again: what they left is what it counted.
     *
     * @return array<int, array<int, array{date: string, quantity: float, amount: float, document: ?string, url: ?string, party: ?string}>>
     */
    public function movements(array $filters): array
    {
        $names = $this->stock->warehouseNames();
        $rows = [];
        $old = [];

        foreach ($this->stock->cardOldPurchases($filters) as $row) {
            $old["{$row->item_id}|{$row->warehouse_id}"][] = $row;
            $rows[$row->item_id][] = $this->row($row, $row->invoice_number, LedgerLink::purchaseInvoice($row->invoice_id), $row->supplier);
        }

        foreach ($this->stock->cardMovements($filters) as $row) {
            if ($row->invoice_id) {
                $rows[$row->item_id][] = $this->row($row, $row->invoice_number, LedgerLink::purchaseInvoice($row->invoice_id), $row->supplier);
                continue;
            }

            if ($row->sale_id) {
                $rows[$row->item_id][] = $this->row($row, $row->sale_number, LedgerLink::salesInvoice($row->sale_id), $row->customer);
                continue;
            }

            // Over all the warehouses a transfer is neither in nor out
            if ($row->type === StockDocument::TYPE_TRANSFER && !$filters['warehouse_id'] && !$filters['cost_center_id']) {
                continue;
            }

            $url = LedgerLink::stockDocument($row->document_id, in_array($row->type, StockDocument::COUNTS, true));

            if ($row->type === StockDocument::TYPE_OPENING) {
                $used = array_filter($old["{$row->item_id}|{$row->warehouse_id}"] ?? [], fn (object $purchase) => $purchase->date <= $row->date);

                if ($used) {
                    $rows[$row->item_id][] = $this->row((object) [
                        'date' => $row->date,
                        'quantity' => -array_sum(array_column($used, 'quantity')),
                        'amount' => -array_sum(array_column($used, 'amount')),
                    ], $row->number, $url, __('Used before the opening count'));
                }
            }

            if ((float) $row->quantity !== 0.0) {
                $rows[$row->item_id][] = $this->row($row, $row->number, $url, implode(' — ', array_filter([
                    StockDocument::typeLabels()[$row->type],
                    $row->type === StockDocument::TYPE_TRANSFER
                        ? __('from :from to :to', ['from' => $names[$row->from_warehouse_id] ?? '', 'to' => $names[$row->to_warehouse_id] ?? ''])
                        : ($names[$row->warehouse_id] ?? null),
                    app()->getLocale() === 'ar' ? $row->reason_ar : ($row->reason_en ?: $row->reason_ar),
                    $row->recipient,
                ])));
            }
        }

        // Stable: rows of one day keep the order they were added in
        return array_map(function (array $itemRows) {
            usort($itemRows, fn (array $a, array $b) => $a['date'] <=> $b['date']);

            return $itemRows;
        }, $rows);
    }

    //------------------------------------------
    private function row(object $row, ?string $document, ?string $url, ?string $party): array
    {
        return [
            'date' => substr((string) $row->date, 0, 10),
            'quantity' => (float) $row->quantity,
            'amount' => (float) $row->amount,
            'document' => $document,
            'url' => $url,
            'party' => $party,
        ];
    }
}
