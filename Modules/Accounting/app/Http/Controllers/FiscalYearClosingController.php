<?php

namespace Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Modules\Accounting\Models\FiscalYear;
use Modules\Accounting\Services\FiscalYearClosingService;
use Throwable;

class FiscalYearClosingController extends Controller
{
    public function __construct(
        protected FiscalYearClosingService $service
    ) {}

    /**
     * Preview: what the closing entry will contain, and why it may be blocked.
     */
    public function preview(int $fiscalYear): View
    {
        $model = FiscalYear::with('translations')->findOrFail($fiscalYear);
        $preview = $this->service->preview($model);

        return view('accounting::fiscal-years.closing', compact('model', 'preview'));
    }

    public function store(int $fiscalYear): RedirectResponse
    {
        $model = FiscalYear::findOrFail($fiscalYear);

        try {
            $entry = $this->service->close($model, auth()->id());
        } catch (Throwable $e) {
            return redirect()
                ->route('accounting.fiscal-years.closing', $model->id)
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('accounting.fiscal-years.index')
            ->with('success', __('تم إقفال السنة المالية بالقيد :number.', ['number' => $entry->entry_number]));
    }
}
