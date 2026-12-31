<?php

namespace Modules\Accounting\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Accounting\Services\FiscalYearService;
use Symfony\Component\HttpFoundation\Response;

/**
 * Opens a screen on the open fiscal year when the request asks for no other period.
 * A closed year shows only when it is chosen in the filters.
 */
class DefaultToOpenFiscalYear
{
    /** These screens also hold what is dated later in the year, so they are not cut at today. */
    private const WHOLE_YEAR_ROUTES = [
        'accounting.receipt-vouchers.index',
        'accounting.payment-vouchers.index',
        'inventory.sales.index',
        'accounting.reports.depreciation-schedule*',
    ];

    //--------------------------------------------------
    public function __construct(protected FiscalYearService $fiscalYears) {}

    //--------------------------------------------------
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET')) {
            $request->merge($this->fiscalYears->periodFor(
                $request->query(),
                $request->routeIs(self::WHOLE_YEAR_ROUTES)
            ));
        }

        return $next($request);
    }
}
