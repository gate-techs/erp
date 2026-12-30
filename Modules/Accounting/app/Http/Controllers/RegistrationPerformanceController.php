<?php

namespace Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Accounting\Services\RegistrationPerformanceService;

/** One report with two addresses: senior management and the financial reports. */
class RegistrationPerformanceController extends Controller
{
    //--------------------------------------------------
    public function __construct(protected RegistrationPerformanceService $service) {}

    //--------------------------------------------------
    /** The page, or its results alone when a filter changes (report-live.js). */
    public function index(Request $request): Response
    {
        $view = $request->ajax() ? '_results' : 'index';

        return response()
            ->view("accounting::reports.registration-performance.{$view}", $this->service->report($request->only(['year', 'branch'])))
            ->header('Vary', 'X-Requested-With');
    }

    //--------------------------------------------------
    public function saveTargets(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'year' => ['required', 'regex:/^20\d{2}-20\d{2}$/'],
            'branches' => ['required', 'array'],
            'branches.*.target' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'branches.*.region' => ['nullable', 'integer', 'min:1', 'max:99'],
        ], [
            'branches.*.target.*' => __('The target must be a whole number.'),
            'branches.*.region.*' => __('The region must be a number from 1 to 99.'),
        ]);

        $this->service->saveTargets($data['year'], $data['branches']);

        return redirect()->to($request->url() . '?' . http_build_query(['year' => $data['year']]))
            ->with('success', __('The targets were saved.'));
    }
}
