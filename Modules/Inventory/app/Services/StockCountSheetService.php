<?php

namespace Modules\Inventory\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Modules\Inventory\Traits\ReadsItemSheets;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The lines of a stock count as an Excel file: download them, write what was counted, and read
 * them back into the form. Nothing is saved here.
 */
class StockCountSheetService
{
    use ReadsItemSheets;

    /** Column => its heading. */
    private const COLUMNS = [
        'code' => 'Item Code',
        'name' => 'Item',
        'unit' => 'Unit',
        'system_quantity' => 'Recorded Stock',
        'counted_quantity' => 'Counted Quantity',
        'unit_cost' => 'Unit Cost',
    ];

    private const REQUIRED = ['code', 'counted_quantity'];

    public function __construct(
        protected StockService $stock
    ) {}

    //------------------------------------------
    public function download(int $entityId, int $warehouseId, array $lines): StreamedResponse
    {
        $items = array_column($this->stock->itemsOfWarehouse($entityId, $warehouseId), null, 'id');
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setRightToLeft(app()->getLocale() === 'ar');

        foreach (array_values(self::COLUMNS) as $index => $heading) {
            $sheet->setCellValueExplicit([$index + 1, 1], __($heading), DataType::TYPE_STRING);
        }

        $sheet->getStyle('A1:F1')->getFont()->setBold(true);
        $sheet->freezePane('A2');
        $row = 2;

        foreach ($lines as $line) {
            if (! $item = $items[(int) ($line['item_id'] ?? 0)] ?? null) {
                continue;
            }

            foreach ([1 => $item['code'], 2 => $item['name'], 3 => $item['unit']] as $column => $text) {
                $sheet->setCellValueExplicit([$column, $row], (string) $text, DataType::TYPE_STRING);
            }

            $sheet->setCellValue([4, $row], $item['quantity']);
            $sheet->setCellValue([5, $row], $this->number((string) ($line['counted_quantity'] ?? '')));
            $sheet->setCellValue([6, $row], $this->number((string) ($line['unit_cost'] ?? '')) ?? $item['cost']);
            $row++;
        }

        $sheet->getStyle('D2:F' . max($row, 1000))->getNumberFormat()->setFormatCode('#,##0.000');

        foreach (['A' => 32, 'B' => 46, 'C' => 14, 'D' => 18, 'E' => 18, 'F' => 14] as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, 'stock_count.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    //------------------------------------------
    /**
     * The lines of the file, or every mistake in it: a file is taken whole or not at all.
     *
     * @return array<int, array{item_id: int, counted_quantity: ?float, unit_cost: ?float}>
     */
    public function read(UploadedFile $file, int $entityId, int $warehouseId): array
    {
        $rows = $this->rows($file);
        $columns = $this->columns(array_shift($rows) ?? []);
        $items = [];
        $lines = [];
        $errors = [];

        foreach ($this->stock->itemsOfWarehouse($entityId, $warehouseId) as $item) {
            $items[$this->normalize($item['code'])] = $item['id'];
        }

        foreach ($rows as $index => $cells) {
            $line = array_map(fn (int $column) => trim((string) ($cells[$column] ?? '')), $columns);

            if (implode('', $line) === '') {
                continue;
            }

            $itemId = $items[$this->normalize($line['code'])] ?? null;
            $cost = $line['unit_cost'] ?? '';
            $mistakes = array_filter([
                $itemId ? null : __('the item ":value" was not found', ['value' => $line['code']]),
                $itemId && isset($lines[$itemId]) ? __('the item is repeated') : null,
                $line['counted_quantity'] === '' || $this->number($line['counted_quantity']) >= 0 && $this->number($line['counted_quantity']) !== null ? null : __('the quantity is not valid'),
                $cost === '' || $this->number($cost) !== null && $this->number($cost) >= 0 ? null : __('the cost is not valid'),
            ]);

            if ($mistakes) {
                // The sheet counts from 1 and starts with the headings
                $errors[] = __('Row :row', ['row' => $index + 2]) . ': ' . implode('، ', $mistakes);
                continue;
            }

            $lines[$itemId] = [
                'item_id' => $itemId,
                'counted_quantity' => $this->number($line['counted_quantity']),
                'unit_cost' => $this->number($cost),
            ];
        }

        if (! $errors && ! $lines) {
            $errors[] = __('The file has no lines.');
        }

        if (count($lines) > StockDocumentService::MAX_LINES) {
            $errors[] = __('The file has more than :count lines.', ['count' => StockDocumentService::MAX_LINES]);
        }

        if ($errors) {
            throw ValidationException::withMessages(['file' => array_slice($errors, 0, 20)]);
        }

        return array_values($lines);
    }
}
