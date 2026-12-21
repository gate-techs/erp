<?php

namespace Modules\Nursery\Http\Controllers;

use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Nursery\Http\Requests\StoreSemesterFeeRequest;
use Modules\Nursery\Http\Requests\UpdateSemesterFeeRequest;
use Modules\Nursery\Models\SemesterFee;
use Modules\Nursery\Services\SemesterFeeService;
use Yajra\DataTables\Facades\DataTables;

class SemesterFeeController extends Controller
{
    public function __construct(
        protected SemesterFeeService $feeService
    ) {}

    /**
     * Display the Academic Fees listing page.
     */
    public function index(): View
    {
        abort_if(!auth()->user()->can('academic.fees.view'), 403);

        $data = $this->feeService->getFormOptions();

        return view('nursery::semester_fees.index', $data);
    }

    /**
     * Server-side DataTables endpoint.
     */
    public function data(Request $request): JsonResponse
    {
        abort_if(!auth()->user()->can('academic.fees.view'), 403);

        $filters = [
            'nursery_id'  => $request->input('nursery_id'),
            'branch_id'   => $request->input('branch_id'),
            'semester_id' => $request->input('semester_id'),
            'stage_id'    => $request->input('stage_id'),
            'status'      => $request->input('status'),
            'search'      => $request->input('search.value'),
        ];

        $query = $this->feeService->getDataTableQuery($filters);
        $locale = app()->getLocale();
        $logoUrl = asset('assets/img/illustrations/astro-logo.png');

        return DataTables::eloquent($query)
            ->addIndexColumn()
            ->addColumn('name_info', function (SemesterFee $item) use ($locale, $logoUrl) {
                $title = $item->translate($locale)?->title
                    ?? $item->translate('ar')?->title
                    ?? $item->translate('en')?->title
                    ?? '-';

                return '<div class="d-flex align-items-center gap-2">
                    <img src="' . $logoUrl . '" alt="" class="rounded" style="width: 28px; height: 28px; object-fit: contain; flex-shrink: 0;">
                    <span class="fw-medium text-heading">' . e($title) . '</span>
                </div>';
            })
            ->addColumn('fee_badge', function (SemesterFee $item) {
                $formatted = fmod((float) $item->fee, 1.0) === 0.0
                    ? number_format((float) $item->fee, 0, '.', '')
                    : number_format((float) $item->fee, 2, '.', '');

                return '<span class="badge bg-label-success fw-semibold px-3 py-2">' . $formatted . '</span>';
            })
            ->addColumn('semester_badge', function (SemesterFee $item) use ($locale) {
                if (!$item->semester) {
                    return '<span class="text-muted">-</span>';
                }
                $title = $item->semester->translate($locale)?->title
                    ?? $item->semester->translate('ar')?->title
                    ?? $item->semester->translate('en')?->title
                    ?? '-';

                return '<span class="badge bg-label-secondary fw-semibold px-3 py-2">' . e($title) . '</span>';
            })
            ->addColumn('stage_badge', function (SemesterFee $item) use ($locale) {
                if (!$item->stage) {
                    return '<span class="text-muted">-</span>';
                }
                $title = $item->stage->translate($locale)?->title
                    ?? $item->stage->translate('ar')?->title
                    ?? $item->stage->translate('en')?->title
                    ?? '-';

                return '<span class="badge bg-label-info fw-semibold px-3 py-2">' . e($title) . '</span>';
            })
            ->addColumn('branch_badge', function (SemesterFee $item) {
                if (!$item->branch) {
                    return '<span class="text-muted">-</span>';
                }
                return '<span class="badge bg-label-danger fw-semibold px-3 py-2">' . e($item->branch->name) . '</span>';
            })
            ->addColumn('nursery_badge', function (SemesterFee $item) {
                if (!$item->nursery) {
                    return '<span class="text-muted">-</span>';
                }
                return '<span class="badge bg-label-primary fw-semibold px-3 py-2">' . e($item->nursery->name) . '</span>';
            })
            ->addColumn('date_formatted', fn (SemesterFee $item) => $item->created_at ? $item->created_at->format('d-m-Y') : '-')
            ->addColumn('status_badge', function (SemesterFee $item) {
                $canToggle = auth()->user()->can('academic.fees.toggle-status');
                $cls = $item->status ? 'bg-label-success' : 'bg-label-danger';
                $label = $item->status ? __('Active') : __('Inactive');

                if ($canToggle) {
                    return '<button type="button" class="badge border-0 ' . $cls . ' fw-semibold px-3 py-2 btn-toggle-fee-status" data-id="' . $item->id . '" title="' . __('Click to toggle status') . '" style="cursor:pointer;">' . $label . '</button>';
                }
                return '<span class="badge ' . $cls . ' fw-semibold px-3 py-2">' . $label . '</span>';
            })
            ->addColumn('created_by_name', fn (SemesterFee $item) => e($item->creator?->name ?? '-'))
            ->addColumn('actions', function (SemesterFee $item) {
                $user = auth()->user();
                $buttons = '';

                if ($user->can('academic.fees.edit')) {
                    $buttons .= '<button type="button" class="btn btn-icon btn-sm btn-text-secondary rounded-pill btn-edit-fee" data-id="' . $item->id . '" title="' . __('Edit') . '">
                        <i class="icon-base bx bx-edit font-18"></i>
                    </button>';
                }

                if ($user->can('academic.fees.create')) {
                    $buttons .= '<button type="button" class="btn btn-icon btn-sm btn-text-secondary rounded-pill btn-duplicate-fee" data-id="' . $item->id . '" title="' . __('Duplicate') . '">
                        <i class="icon-base bx bx-copy font-18"></i>
                    </button>';
                }

                if ($user->can('academic.fees.delete')) {
                    $buttons .= '<button type="button" class="btn btn-icon btn-sm btn-text-danger rounded-pill btn-delete-fee" data-id="' . $item->id . '" title="' . __('Delete') . '">
                        <i class="icon-base bx bx-trash font-18"></i>
                    </button>';
                }

                return $buttons ? '<div class="d-inline-flex align-items-center gap-1">' . $buttons . '</div>' : '-';
            })
            ->rawColumns(['name_info', 'fee_badge', 'semester_badge', 'stage_badge', 'branch_badge', 'nursery_badge', 'status_badge', 'actions'])
            ->make(true);
    }

    /**
     * Get single semester fee details (JSON) for offcanvas edit form.
     */
    public function show(int $id): JsonResponse
    {
        abort_if(!auth()->user()->can('academic.fees.view'), 403);

        $fee = $this->feeService->getById($id);
        if (!$fee) {
            return response()->json(['success' => false, 'message' => __('Academic fee record not found.')], 404);
        }

        return response()->json([
            'success' => true,
            'data'    => [
                'id'          => $fee->id,
                'nursery_id'  => $fee->nursery_id,
                'branch_id'   => $fee->branch_id,
                'semester_id' => $fee->semester_id,
                'stage_id'    => $fee->stage_id,
                'title_en'    => $fee->translate('en')?->title ?? '',
                'title_ar'    => $fee->translate('ar')?->title ?? '',
                'body_en'     => $fee->translate('en')?->body ?? '',
                'body_ar'     => $fee->translate('ar')?->body ?? '',
                'fee'         => $fee->fee,
                'sort'        => $fee->sort,
                'status'      => $fee->status ? 1 : 0,
            ],
        ]);
    }

    /**
     * Store a newly created semester fee.
     */
    public function store(StoreSemesterFeeRequest $request): JsonResponse
    {
        try {
            $fee = $this->feeService->create($request->validated(), auth()->id());

            return response()->json([
                'success' => true,
                'message' => __('Academic fee created successfully.'),
                'data'    => ['id' => $fee->id],
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Update an existing semester fee.
     */
    public function update(UpdateSemesterFeeRequest $request, int $id): JsonResponse
    {
        try {
            $this->feeService->update($id, $request->validated(), auth()->id());

            return response()->json([
                'success' => true,
                'message' => __('Academic fee updated successfully.'),
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Duplicate an existing semester fee.
     */
    public function duplicate(int $id): JsonResponse
    {
        abort_if(!auth()->user()->can('academic.fees.create'), 403);

        try {
            $copy = $this->feeService->duplicate($id, auth()->id());

            return response()->json([
                'success' => true,
                'message' => __('Academic fee duplicated successfully.'),
                'data'    => ['id' => $copy->id],
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Toggle active/inactive status.
     */
    public function toggleStatus(int $id): JsonResponse
    {
        abort_if(!auth()->user()->can('academic.fees.toggle-status'), 403);

        try {
            $fee = $this->feeService->toggleStatus($id, auth()->id());

            return response()->json([
                'success' => true,
                'message' => __('Status updated successfully.'),
                'status'  => $fee->status ? 1 : 0,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Delete a semester fee.
     */
    public function destroy(int $id): JsonResponse
    {
        abort_if(!auth()->user()->can('academic.fees.delete'), 403);

        try {
            $this->feeService->delete($id, auth()->id());

            return response()->json([
                'success' => true,
                'message' => __('Academic fee deleted successfully.'),
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }
}
