<?php

namespace Modules\Nursery\Http\Controllers;

use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Nursery\Http\Requests\StoreStudentSemesterFeeRequest;
use Modules\Nursery\Http\Requests\UpdateStudentSemesterFeeRequest;
use Modules\Nursery\Models\StudentSemesterFee;
use Modules\Nursery\Services\StudentSemesterFeeService;
use Yajra\DataTables\Facades\DataTables;

class StudentSemesterFeeController extends Controller
{
    public function __construct(
        protected StudentSemesterFeeService $studentFeeService
    ) {}

    /**
     * Display the Student Fees listing page.
     */
    public function index(): View
    {
        abort_if(!auth()->user()->can('academic.student-fees.view'), 403);

        $data = $this->studentFeeService->getFormOptions();

        return view('nursery::student_fees.index', $data);
    }

    /**
     * Server-side DataTables endpoint.
     */
    public function data(Request $request): JsonResponse
    {
        abort_if(!auth()->user()->can('academic.student-fees.view'), 403);

        $filters = [
            'student_id'      => $request->input('student_id'),
            'semester_fee_id' => $request->input('semester_fee_id'),
            'branch_id'       => $request->input('branch_id'),
            'search'          => $request->input('search.value'),
        ];

        $locale = app()->getLocale();
        $studentNames = $this->studentFeeService->getStudentNamesMap($locale);
        $query = $this->studentFeeService->getDataTableQuery($filters);

        return DataTables::eloquent($query)
            ->addIndexColumn()
            ->addColumn('student_name', function (StudentSemesterFee $item) use ($studentNames) {
                $name = $studentNames[$item->student_id] ?? ($item->student?->name ?? '-');
                return '<span class="fw-medium text-heading">' . e($name) . '</span>';
            })
            ->addColumn('semester_fee_badge', function (StudentSemesterFee $item) use ($locale) {
                $title = $item->semesterFee?->translate($locale)?->title
                    ?? $item->semesterFee?->translate('ar')?->title
                    ?? $item->semesterFee?->translate('en')?->title
                    ?? '-';

                return '<span class="badge bg-label-primary fw-semibold px-3 py-2">' . e($title) . '</span>';
            })
            ->addColumn('months_badge', function (StudentSemesterFee $item) {
                return '<span class="badge bg-label-info fw-semibold px-3 py-2">' . (int) $item->months_count . '</span>';
            })
            ->addColumn('payments_badge', function (StudentSemesterFee $item) {
                $count = (int) ($item->payments_count ?? 0);
                $url = route('academic.student-fees.payments.index', $item->id);
                return '<a href="' . $url . '" class="badge bg-label-success fw-semibold px-3 py-2 text-decoration-none" title="' . __('View Payments') . '">' . $count . '</a>';
            })
            ->addColumn('created_by_name', fn (StudentSemesterFee $item) => e($item->creator?->name ?? '-'))
            ->addColumn('actions', function (StudentSemesterFee $item) {
                $user = auth()->user();
                $canManage = $user->can('academic.student-fees.create');
                $buttons = '';

                if ($canManage) {
                    $buttons .= '<button type="button" class="btn btn-icon btn-sm btn-text-secondary rounded-pill btn-edit-student-fee" data-id="' . $item->id . '" title="' . __('Edit') . '">
                        <i class="icon-base bx bx-edit font-18"></i>
                    </button>';
                    $buttons .= '<button type="button" class="btn btn-icon btn-sm btn-text-danger rounded-pill btn-delete-student-fee" data-id="' . $item->id . '" title="' . __('Delete') . '">
                        <i class="icon-base bx bx-trash font-18"></i>
                    </button>';
                }

                return $buttons ? '<div class="d-inline-flex align-items-center gap-1">' . $buttons . '</div>' : '-';
            })
            ->rawColumns(['student_name', 'semester_fee_badge', 'months_badge', 'payments_badge', 'actions'])
            ->make(true);
    }

    /**
     * Get single student fee details + payments (JSON).
     */
    public function show(int $id): JsonResponse
    {
        abort_if(!auth()->user()->can('academic.student-fees.view'), 403);

        $item = $this->studentFeeService->getById($id);
        if (!$item) {
            return response()->json(['success' => false, 'message' => __('Student fee record not found.')], 404);
        }

        $locale = app()->getLocale();
        $feeTitle = $item->semesterFee?->translate($locale)?->title
            ?? $item->semesterFee?->translate('ar')?->title
            ?? $item->semesterFee?->translate('en')?->title
            ?? '-';

        return response()->json([
            'success' => true,
            'data'    => [
                'id'              => $item->id,
                'student_id'      => $item->student_id,
                'student_name'    => $item->student?->name ?? '-',
                'semester_fee_id' => $item->semester_fee_id,
                'semester_fee'    => $feeTitle,
                'fee_amount'      => (float) ($item->semesterFee?->fee ?? 0),
                'months_count'    => (int) $item->months_count,
                'payments'        => $item->payments->map(fn ($p) => [
                    'id'             => $p->id,
                    'amount'         => number_format((float) $p->amount, 2),
                    'payment_date'   => $p->payment_date ? $p->payment_date->format('Y-m-d') : '-',
                    'invoice_key'    => $p->invoice_key ?: '-',
                    'payment_method' => $p->payment_method ?: '-',
                    'payment_status' => $p->payment_status ?: ($p->is_paid ? 'PAID' : 'UNPAID'),
                    'is_paid'        => (bool) $p->is_paid,
                ])->values(),
            ],
        ]);
    }

    /**
     * Store a newly created student fee.
     */
    public function store(StoreStudentSemesterFeeRequest $request): JsonResponse
    {
        try {
            $item = $this->studentFeeService->create($request->validated(), auth()->id());

            return response()->json([
                'success' => true,
                'message' => __('Student fee created successfully.'),
                'data'    => ['id' => $item->id],
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Update an existing student fee.
     */
    public function update(UpdateStudentSemesterFeeRequest $request, int $id): JsonResponse
    {
        try {
            $this->studentFeeService->update($id, $request->validated(), auth()->id());

            return response()->json([
                'success' => true,
                'message' => __('Student fee updated successfully.'),
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Delete a student fee.
     */
    public function destroy(int $id): JsonResponse
    {
        abort_if(!auth()->user()->can('academic.student-fees.create'), 403);

        try {
            $this->studentFeeService->delete($id, auth()->id());

            return response()->json([
                'success' => true,
                'message' => __('Student fee deleted successfully.'),
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Display the dedicated Financial Payments page for a specific Student Fee.
     */
    public function paymentsIndex(int $id): View
    {
        abort_if(!auth()->user()->can('academic.student-fees.view'), 403);

        $studentFee = $this->studentFeeService->getById($id);
        abort_if(!$studentFee, 404);

        return view('nursery::student_fees.payments.index', compact('studentFee'));
    }

    /**
     * Server-side DataTables endpoint for a Student Fee's payments.
     */
    public function paymentsData(Request $request, int $id): JsonResponse
    {
        abort_if(!auth()->user()->can('academic.student-fees.view'), 403);

        $query = $this->studentFeeService->getPaymentsQuery($id, [
            'is_paid' => $request->input('is_paid'),
            'search'  => $request->input('search.value'),
        ]);

        return DataTables::eloquent($query)
            ->addIndexColumn()
            ->addColumn('amount_formatted', fn ($p) => '<span class="fw-semibold text-heading">' . number_format((float) $p->amount, 2) . '</span>')
            ->addColumn('payment_date_formatted', fn ($p) => $p->payment_date ? $p->payment_date->format('Y-m-d') : '-')
            ->addColumn('invoice_key_formatted', fn ($p) => '<span class="font-monospace small">' . e($p->invoice_key ?: '') . '</span>')
            ->addColumn('payment_id_formatted', fn ($p) => e($p->payment_id ?: ''))
            ->addColumn('transaction_id_formatted', fn ($p) => e($p->transaction_id ?: ''))
            ->addColumn('ref_id_formatted', fn ($p) => e($p->ref_id ?: ''))
            ->addColumn('track_id_formatted', fn ($p) => e($p->track_id ?: ''))
            ->addColumn('payment_method_formatted', fn ($p) => e($p->payment_method ?: '-'))
            ->addColumn('status_badge', function ($p) {
                if ($p->is_paid) {
                    return '<span class="badge bg-label-success fw-semibold px-3 py-2">' . __('Paid') . '</span>';
                }
                return '<span class="badge bg-label-warning fw-semibold px-3 py-2">' . e($p->payment_status ?: 'UNPAID') . '</span>';
            })
            ->addColumn('created_by_name', fn ($p) => '-')
            ->addColumn('actions', function ($p) use ($id) {
                $user = auth()->user();
                $showUrl = route('academic.student-fees.payments.show', ['id' => $id, 'paymentId' => $p->id]);
                $canManage = $user->can('academic.student-fees.payments.create') || $user->can('academic.student-fees.create');

                $buttons = '<a href="' . $showUrl . '" class="btn btn-icon btn-sm btn-text-secondary rounded-pill" title="' . __('View Receipt') . '">
                    <i class="icon-base bx bx-show font-18"></i>
                </a>';

                if ($canManage && !$p->is_paid) {
                    $buttons .= '<button type="button" class="btn btn-icon btn-sm btn-text-secondary rounded-pill btn-edit-payment" data-id="' . $p->id . '" title="' . __('Edit') . '">
                        <i class="icon-base bx bx-edit font-18"></i>
                    </button>';
                }

                if ($canManage) {
                    $buttons .= '<button type="button" class="btn btn-icon btn-sm btn-text-danger rounded-pill btn-delete-payment" data-id="' . $p->id . '" title="' . __('Delete') . '">
                        <i class="icon-base bx bx-trash font-18"></i>
                    </button>';
                }

                return '<div class="d-inline-flex align-items-center gap-1">' . $buttons . '</div>';
            })
            ->rawColumns(['amount_formatted', 'invoice_key_formatted', 'status_badge', 'actions'])
            ->make(true);
    }

    /**
     * Display the dedicated Payment Receipt details page.
     */
    public function showPayment(int $id, int $paymentId): View
    {
        abort_if(!auth()->user()->can('academic.student-fees.view'), 403);

        $payment = $this->studentFeeService->getPaymentById($id, $paymentId);
        abort_if(!$payment, 404);

        $studentFee = $payment->studentSemesterFee;

        return view('nursery::student_fees.payments.show', compact('studentFee', 'payment'));
    }

    /**
     * Return single payment details as JSON (for Edit Offcanvas).
     */
    public function paymentJson(int $id, int $paymentId): JsonResponse
    {
        abort_if(!auth()->user()->can('academic.student-fees.view'), 403);

        $payment = $this->studentFeeService->getPaymentById($id, $paymentId);
        if (!$payment) {
            return response()->json(['success' => false, 'message' => __('Payment record not found.')], 404);
        }

        return response()->json([
            'success' => true,
            'data'    => [
                'id'             => $payment->id,
                'amount'         => (float) $payment->amount,
                'payment_date'   => $payment->payment_date ? $payment->payment_date->format('Y-m-d') : '',
                'invoice_key'    => $payment->invoice_key ?? '',
                'payment_id'     => $payment->payment_id ?? '',
                'transaction_id' => $payment->transaction_id ?? '',
                'ref_id'         => $payment->ref_id ?? '',
                'track_id'       => $payment->track_id ?? '',
                'payment_method' => $payment->payment_method ?? 'Cash',
                'payment_status' => $payment->is_paid ? 'PAID' : 'UNPAID',
            ],
        ]);
    }

    /**
     * Record a new payment against a student fee.
     */
    public function storePayment(Request $request, int $id): JsonResponse
    {
        abort_if(!auth()->user()->can('academic.student-fees.payments.create'), 403);

        $validated = $request->validate([
            'amount'         => ['required', 'numeric', 'min:0.01'],
            'payment_date'   => ['required', 'date'],
            'invoice_key'    => ['nullable', 'string', 'max:191'],
            'payment_id'     => ['nullable', 'string', 'max:191'],
            'transaction_id' => ['nullable', 'string', 'max:191'],
            'ref_id'         => ['nullable', 'string', 'max:191'],
            'track_id'       => ['nullable', 'string', 'max:191'],
            'payment_method' => ['required', 'string', 'max:100'],
            'payment_status' => ['required', 'in:PAID,UNPAID'],
        ]);

        try {
            $this->studentFeeService->addPayment($id, $validated);

            return response()->json([
                'success' => true,
                'message' => __('Payment recorded successfully.'),
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Update an existing payment.
     */
    public function updatePayment(Request $request, int $id, int $paymentId): JsonResponse
    {
        abort_if(!(auth()->user()->can('academic.student-fees.payments.create') || auth()->user()->can('academic.student-fees.create')), 403);

        $validated = $request->validate([
            'amount'         => ['required', 'numeric', 'min:0.01'],
            'payment_date'   => ['required', 'date'],
            'invoice_key'    => ['nullable', 'string', 'max:191'],
            'payment_id'     => ['nullable', 'string', 'max:191'],
            'transaction_id' => ['nullable', 'string', 'max:191'],
            'ref_id'         => ['nullable', 'string', 'max:191'],
            'track_id'       => ['nullable', 'string', 'max:191'],
            'payment_method' => ['required', 'string', 'max:100'],
            'payment_status' => ['required', 'in:PAID,UNPAID'],
        ]);

        try {
            $this->studentFeeService->updatePayment($id, $paymentId, $validated);

            return response()->json([
                'success' => true,
                'message' => __('Payment updated successfully.'),
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Delete a payment.
     */
    public function destroyPayment(int $id, int $paymentId): JsonResponse
    {
        abort_if(!(auth()->user()->can('academic.student-fees.payments.create') || auth()->user()->can('academic.student-fees.create')), 403);

        try {
            $this->studentFeeService->deletePayment($id, $paymentId);

            return response()->json([
                'success' => true,
                'message' => __('Payment deleted successfully.'),
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }
}
