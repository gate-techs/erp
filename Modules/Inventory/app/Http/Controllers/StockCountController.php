<?php

namespace Modules\Inventory\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Inventory\Models\StockDocument;
use Modules\Inventory\Services\StockCountSheetService;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Counts of a warehouse, and the settlement of their differences. */
class StockCountController extends StockDocumentController
{
    protected const TYPES = StockDocument::COUNTS;
    protected const SCREEN = 'inventory.counts';

    //------------------------------------------
    /** The lines of the form as an Excel file, to fill while counting. */
    public function downloadSheet(Request $request, StockCountSheetService $sheet): StreamedResponse
    {
        $data = $request->validate([
            'entity_id' => ['required', 'integer'],
            'warehouse_id' => ['required', 'integer'],
            'lines' => ['nullable', 'json'],
        ]);

        return $sheet->download((int) $data['entity_id'], (int) $data['warehouse_id'], json_decode($data['lines'] ?? '[]', true) ?: []);
    }

    //------------------------------------------
    /** The lines of an uploaded file, for the form. */
    public function readSheet(Request $request, StockCountSheetService $sheet): JsonResponse
    {
        $data = $request->validate([
            'entity_id' => ['required', 'integer'],
            'warehouse_id' => ['required', 'integer'],
            'file' => ['required', 'file', 'max:4096', 'extensions:xlsx,xls,csv'],
        ]);

        return response()->json(['lines' => $sheet->read($request->file('file'), (int) $data['entity_id'], (int) $data['warehouse_id'])]);
    }
}
