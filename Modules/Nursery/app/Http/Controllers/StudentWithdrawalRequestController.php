<?php

namespace Modules\Nursery\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Modules\Nursery\Models\Classroom;
use Modules\Nursery\Models\Nursery;
use Modules\Nursery\Models\NurseryBranch;
use Modules\Nursery\Models\Student;
use Modules\Nursery\Models\StudentWithdrawalRequest;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Yajra\DataTables\Facades\DataTables;

class StudentWithdrawalRequestController extends Controller
{
    /**
     * Display the Student Withdrawal Requests listing page.
     */
    public function index(): View
    {
        abort_if(!auth()->user()->can('academic.withdrawal-requests.view'), 403);

        $nurseries  = Nursery::with('translations')->orderBy('id')->get();
        $branches   = NurseryBranch::with('translations')->orderBy('id')->get();
        $totalCount = StudentWithdrawalRequest::count();

        return view('nursery::withdrawal_requests.index', compact('nurseries', 'branches', 'totalCount'));
    }

    /**
     * Server-side DataTables endpoint.
     */
    public function data(Request $request): JsonResponse
    {
        abort_if(!auth()->user()->can('academic.withdrawal-requests.view'), 403);

        $locale = app()->getLocale();

        $query = $this->buildFilteredQuery($request);

        // Preload translations maps for fast lookup without N+1
        $studentNames = $this->loadStudentNamesMap($locale);
        $classroomNames = $this->loadClassroomNamesMap($locale);

        return DataTables::eloquent($query)
            ->addIndexColumn()
            ->addColumn('nursery_badge', function (StudentWithdrawalRequest $item) {
                $name = $item->nursery?->name ?? '-';
                return '<span class="badge bg-label-info fw-semibold px-3 py-2">' . e($name) . '</span>';
            })
            ->addColumn('branch_badge', function (StudentWithdrawalRequest $item) {
                $name = $item->branch?->name ?? '-';
                return '<span class="badge bg-label-danger fw-semibold px-3 py-2">' . e($name) . '</span>';
            })
            ->addColumn('student_name', function (StudentWithdrawalRequest $item) use ($studentNames) {
                return e($studentNames[$item->student_id] ?? ($item->student?->name ?? '-'));
            })
            ->addColumn('civil_id_formatted', fn (StudentWithdrawalRequest $item) => '<span class="font-monospace">' . e($item->civil_id ?: '-') . '</span>')
            ->addColumn('classroom_name', function (StudentWithdrawalRequest $item) use ($classroomNames) {
                return e($classroomNames[$item->classroom_id] ?? ($item->classroom?->name ?? '-'));
            })
            ->addColumn('parent_name', fn (StudentWithdrawalRequest $item) => e($item->parent?->name ?? '-'))
            ->addColumn('date_formatted', fn (StudentWithdrawalRequest $item) => $item->date ? $item->date->format('Y-m-d') : '-')
            ->addColumn('status_badge', function (StudentWithdrawalRequest $item) {
                if ($item->status_key === 'completed') {
                    return '<span class="badge bg-label-success fw-semibold px-3 py-2">' . __('Completed') . '</span>';
                }
                if ($item->status_key === 'rejected') {
                    return '<span class="badge bg-label-danger fw-semibold px-3 py-2">' . __('Rejected') . '</span>';
                }
                return '<span class="badge bg-label-warning fw-semibold px-3 py-2">' . __('Pending') . '</span>';
            })
            ->addColumn('created_by_name', fn (StudentWithdrawalRequest $item) => e($item->creator?->name ?? $item->parent?->name ?? '-'))
            ->addColumn('actions', function (StudentWithdrawalRequest $item) {
                $user = auth()->user();
                $buttons = '';

                // PDF / Print Report
                if ($user->can('academic.withdrawal-requests.view')) {
                    $pdfUrl = route('academic.withdrawal-requests.pdf', $item->id);
                    $buttons .= '<a href="' . $pdfUrl . '" target="_blank" class="btn btn-icon btn-sm btn-text-secondary rounded-pill" title="' . __('Print PDF') . '">
                        <i class="icon-base bx bxs-file-pdf font-20"></i>
                    </a>';
                }

                // Edit
                if ($user->can('academic.withdrawal-requests.edit')) {
                    $editUrl = route('academic.withdrawal-requests.edit', $item->id);
                    $buttons .= '<a href="' . $editUrl . '" class="btn btn-icon btn-sm btn-text-secondary rounded-pill" title="' . __('Edit') . '">
                        <i class="icon-base bx bx-edit font-20"></i>
                    </a>';
                }

                // Delete
                if ($user->can('academic.withdrawal-requests.delete')) {
                    $buttons .= '<button type="button" class="btn btn-icon btn-sm btn-text-danger rounded-pill btn-delete-withdrawal" data-id="' . $item->id . '" title="' . __('Delete') . '">
                        <i class="icon-base bx bx-trash font-20"></i>
                    </button>';
                }

                return $buttons ? '<div class="d-inline-flex align-items-center gap-1">' . $buttons . '</div>' : '-';
            })
            ->rawColumns(['nursery_badge', 'branch_badge', 'civil_id_formatted', 'status_badge', 'actions'])
            ->make(true);
    }

    /**
     * Show form to create a new withdrawal request.
     */
    public function create(): View
    {
        abort_if(!auth()->user()->can('academic.withdrawal-requests.create'), 403);

        $requestModel = new StudentWithdrawalRequest([
            'date' => now()->toDateString(),
        ]);

        return view('nursery::withdrawal_requests.form', $this->getFormViewData($requestModel));
    }

    /**
     * Store a newly created withdrawal request.
     */
    public function store(Request $request)
    {
        abort_if(!auth()->user()->can('academic.withdrawal-requests.create'), 403);

        $validated = $request->validate([
            'nursery_id'                     => ['required', 'integer', 'exists:nurseries,id'],
            'parent_id'                      => ['required', 'integer', 'exists:users,id'],
            'student_id'                     => ['required', 'integer', 'exists:students,id'],
            'branch_id'                      => ['required', 'integer', 'exists:nursery_branches,id'],
            'classroom_id'                   => ['required', 'integer', 'exists:classrooms,id'],
            'civil_id'                       => ['required', 'string', 'max:191'],
            'date'                           => ['nullable', 'date'],
            'country_code'                   => ['nullable', 'string', 'max:20'],
            'mobile'                         => ['nullable', 'string', 'max:50'],
            'reason_for_cancellation'        => ['nullable', 'string'],
            'parental_financial_obligations' => ['nullable', 'string'],
            'management_report'              => ['nullable', 'string'],
            'parent_signature_data'          => ['nullable', 'string'],
            'manager_signature_data'         => ['nullable', 'string'],
        ]);

        $parent = User::find($validated['parent_id']);

        $parentSigPath = $this->saveSignatureBase64($validated['parent_signature_data'] ?? null, 'parent');
        $managerSigPath = $this->saveSignatureBase64($validated['manager_signature_data'] ?? null, 'manager');

        $record = StudentWithdrawalRequest::create([
            'nursery_id'                     => $validated['nursery_id'],
            'branch_id'                      => $validated['branch_id'],
            'student_id'                     => $validated['student_id'],
            'civil_id'                       => $validated['civil_id'],
            'classroom_id'                   => $validated['classroom_id'],
            'parent_id'                      => $validated['parent_id'],
            'country_code'                   => $validated['country_code'] ?? $parent?->country_code ?? '+965',
            'mobile'                         => $validated['mobile'] ?? $parent?->mobile ?? $parent?->phone,
            'date'                           => $validated['date'] ?? now()->toDateString(),
            'reason_for_cancellation'        => $validated['reason_for_cancellation'] ?? null,
            'parental_financial_obligations' => $validated['parental_financial_obligations'] ?? null,
            'management_report'              => $validated['management_report'] ?? null,
            'parent_signature'               => $parentSigPath,
            'manager_signature'              => $managerSigPath,
            'created_by'                     => auth()->id(),
            'updated_by'                     => auth()->id(),
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'success'  => true,
                'message'  => __('Withdrawal request created successfully.'),
                'redirect' => route('academic.withdrawal-requests.index'),
                'id'       => $record->id,
            ]);
        }

        return redirect()
            ->route('academic.withdrawal-requests.index')
            ->with('success', __('Withdrawal request created successfully.'));
    }

    /**
     * Show form to edit an existing withdrawal request.
     */
    public function edit(int $id): View
    {
        abort_if(!auth()->user()->can('academic.withdrawal-requests.edit'), 403);

        $requestModel = StudentWithdrawalRequest::findOrFail($id);

        return view('nursery::withdrawal_requests.form', $this->getFormViewData($requestModel));
    }

    /**
     * Update an existing withdrawal request.
     */
    public function update(Request $request, int $id)
    {
        abort_if(!auth()->user()->can('academic.withdrawal-requests.edit'), 403);

        $record = StudentWithdrawalRequest::findOrFail($id);

        $validated = $request->validate([
            'nursery_id'                     => ['required', 'integer', 'exists:nurseries,id'],
            'parent_id'                      => ['required', 'integer', 'exists:users,id'],
            'student_id'                     => ['required', 'integer', 'exists:students,id'],
            'branch_id'                      => ['required', 'integer', 'exists:nursery_branches,id'],
            'classroom_id'                   => ['required', 'integer', 'exists:classrooms,id'],
            'civil_id'                       => ['required', 'string', 'max:191'],
            'date'                           => ['nullable', 'date'],
            'country_code'                   => ['nullable', 'string', 'max:20'],
            'mobile'                         => ['nullable', 'string', 'max:50'],
            'reason_for_cancellation'        => ['nullable', 'string'],
            'parental_financial_obligations' => ['nullable', 'string'],
            'management_report'              => ['nullable', 'string'],
            'parent_signature_data'          => ['nullable', 'string'],
            'manager_signature_data'         => ['nullable', 'string'],
            'clear_parent_signature'         => ['nullable', 'boolean'],
            'clear_manager_signature'        => ['nullable', 'boolean'],
        ]);

        $parent = User::find($validated['parent_id']);

        $parentSigPath = $record->parent_signature;
        if (!empty($validated['clear_parent_signature'])) {
            $parentSigPath = null;
        }
        if (!empty($validated['parent_signature_data']) && str_starts_with($validated['parent_signature_data'], 'data:image/')) {
            $parentSigPath = $this->saveSignatureBase64($validated['parent_signature_data'], 'parent');
        }

        $managerSigPath = $record->manager_signature;
        if (!empty($validated['clear_manager_signature'])) {
            $managerSigPath = null;
        }
        if (!empty($validated['manager_signature_data']) && str_starts_with($validated['manager_signature_data'], 'data:image/')) {
            $managerSigPath = $this->saveSignatureBase64($validated['manager_signature_data'], 'manager');
        }

        $record->update([
            'nursery_id'                     => $validated['nursery_id'],
            'branch_id'                      => $validated['branch_id'],
            'student_id'                     => $validated['student_id'],
            'civil_id'                       => $validated['civil_id'],
            'classroom_id'                   => $validated['classroom_id'],
            'parent_id'                      => $validated['parent_id'],
            'country_code'                   => $validated['country_code'] ?? $record->country_code ?? $parent?->country_code ?? '+965',
            'mobile'                         => $validated['mobile'] ?? $record->mobile ?? $parent?->mobile ?? $parent?->phone,
            'date'                           => $validated['date'] ?? $record->date ?? now()->toDateString(),
            'reason_for_cancellation'        => $validated['reason_for_cancellation'] ?? null,
            'parental_financial_obligations' => $validated['parental_financial_obligations'] ?? null,
            'management_report'              => $validated['management_report'] ?? null,
            'parent_signature'               => $parentSigPath,
            'manager_signature'              => $managerSigPath,
            'updated_by'                     => auth()->id(),
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'success'  => true,
                'message'  => __('Withdrawal request updated successfully.'),
                'redirect' => route('academic.withdrawal-requests.index'),
            ]);
        }

        return redirect()
            ->route('academic.withdrawal-requests.index')
            ->with('success', __('Withdrawal request updated successfully.'));
    }

    /**
     * Soft-delete a withdrawal request.
     */
    public function destroy(int $id): JsonResponse
    {
        abort_if(!auth()->user()->can('academic.withdrawal-requests.delete'), 403);

        $record = StudentWithdrawalRequest::findOrFail($id);
        $record->update(['deleted_by' => auth()->id()]);
        $record->delete();

        return response()->json([
            'success' => true,
            'message' => __('Withdrawal request deleted successfully.'),
        ]);
    }

    /**
     * Printable 2-page PDF report matching the official Astro Leaders Academy form.
     */
    public function pdf(int $id): View
    {
        abort_if(!auth()->user()->can('academic.withdrawal-requests.view'), 403);

        $record = StudentWithdrawalRequest::with([
            'nursery.translations',
            'branch.translations',
            'branch.employee',
            'student',
            'classroom',
            'parent',
            'creator',
        ])->findOrFail($id);

        return view('nursery::withdrawal_requests.print', compact('record'));
    }

    /**
     * Export filtered withdrawal requests to CSV (Excel UTF-8 BOM).
     */
    public function export(Request $request): StreamedResponse
    {
        abort_if(!auth()->user()->can('academic.withdrawal-requests.view'), 403);

        $locale = app()->getLocale();
        $records = $this->buildFilteredQuery($request)->get();
        $studentNames = $this->loadStudentNamesMap($locale);
        $classroomNames = $this->loadClassroomNamesMap($locale);

        $fileName = 'student_withdrawal_requests_' . now()->format('Y-m-d_H-i-s') . '.csv';

        return response()->streamDownload(function () use ($records, $studentNames, $classroomNames) {
            $handle = fopen('php://output', 'w');
            // UTF-8 BOM for Arabic Excel compatibility
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($handle, [
                '#',
                __('Nursery'),
                __('Branch'),
                __('Student Name'),
                __('Civil ID'),
                __('Classroom'),
                __('Parent Name'),
                __('Mobile'),
                __('Date'),
                __('Status'),
                __('Reason for cancellation'),
                __('Parental Financial Obligations'),
                __('Management Report'),
                __('Created By'),
            ]);

            foreach ($records as $index => $row) {
                fputcsv($handle, [
                    $index + 1,
                    $row->nursery?->name ?? '-',
                    $row->branch?->name ?? '-',
                    $studentNames[$row->student_id] ?? ($row->student?->name ?? '-'),
                    $row->civil_id ?? '-',
                    $classroomNames[$row->classroom_id] ?? ($row->classroom?->name ?? '-'),
                    $row->parent?->name ?? '-',
                    trim(($row->country_code ?? '') . ' ' . ($row->mobile ?? '')),
                    $row->date ? $row->date->format('Y-m-d') : '-',
                    match ($row->status_key) {
                        'completed' => __('Completed'),
                        'rejected' => __('Rejected'),
                        default => __('Pending'),
                    },
                    $row->reason_for_cancellation ?? '',
                    $row->parental_financial_obligations ?? '',
                    $row->management_report ?? '',
                    $row->creator?->name ?? $row->parent?->name ?? '-',
                ]);
            }

            fclose($handle);
        }, $fileName, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * AJAX: Get students belonging to a selected parent (and optional nursery).
     */
    public function studentsByParent(Request $request): JsonResponse
    {
        abort_if(!auth()->user()->can('academic.withdrawal-requests.view'), 403);

        $parentId = (int) $request->input('parent_id');
        $nurseryId = $request->filled('nursery_id') ? (int) $request->input('nursery_id') : null;

        if (!$parentId) {
            return response()->json(['students' => []]);
        }

        $locale = app()->getLocale();
        $studentNames = $this->loadStudentNamesMap($locale);

        $query = Student::where('parent_id', $parentId);
        if ($nurseryId) {
            $query->where('nursery_id', $nurseryId);
        }

        $parent = User::find($parentId);
        $students = $query->orderBy('id', 'desc')->get()->map(function (Student $s) use ($studentNames, $parent) {
            return [
                'id'           => $s->id,
                'name'         => $studentNames[$s->id] ?? ('#' . $s->id),
                'nursery_id'   => $s->nursery_id,
                'branch_id'    => $s->branch_id,
                'classroom_id' => $s->classroom_id,
                'civil_id'     => $s->civil_id,
                'country_code' => $parent?->country_code ?? '+965',
                'mobile'       => $parent?->mobile ?? $parent?->phone ?? '',
            ];
        });

        return response()->json(['students' => $students]);
    }

    /**
     * Build filtered base query for DataTables & CSV Export.
     */
    protected function buildFilteredQuery(Request $request)
    {
        $query = StudentWithdrawalRequest::with([
            'nursery.translations',
            'branch.translations',
            'parent',
            'creator',
        ])->orderBy('id', 'desc');

        if ($request->filled('nursery_id')) {
            $query->where('nursery_id', $request->nursery_id);
        }

        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->branch_id);
        }

        if ($request->filled('date')) {
            $query->whereDate('date', $request->date);
        }

        if ($request->filled('status')) {
            if ($request->status === 'completed') {
                $query->where('finance_status', '!=', StudentWithdrawalRequest::FINANCE_REJECTED)
                    ->where(fn ($q) => $q->where('finance_status', StudentWithdrawalRequest::FINANCE_APPROVED)->orWhere('manager_signature', '!=', ''));
            } elseif ($request->status === 'rejected') {
                $query->where('finance_status', StudentWithdrawalRequest::FINANCE_REJECTED);
            } elseif ($request->status === 'pending') {
                $query->where('finance_status', StudentWithdrawalRequest::FINANCE_PENDING)->where(function ($q) {
                    $q->whereNull('manager_signature')->orWhere('manager_signature', '');
                });
            }
        }

        $search = $request->input('search.value') ?? $request->input('search_text');
        if (!empty($search) && is_string($search)) {
            $search = trim($search);
            $matchingStudentIds = DB::table('student_translations')
                ->where('student_name', 'like', "%{$search}%")
                ->pluck('student_id')
                ->unique()
                ->all();

            $matchingClassroomIds = DB::table('classroom_translations')
                ->where('title', 'like', "%{$search}%")
                ->pluck('classroom_id')
                ->unique()
                ->all();

            $query->where(function ($q) use ($search, $matchingStudentIds, $matchingClassroomIds) {
                $q->where('civil_id', 'like', "%{$search}%")
                    ->orWhere('mobile', 'like', "%{$search}%")
                    ->orWhere('reason_for_cancellation', 'like', "%{$search}%")
                    ->orWhereHas('parent', fn ($pq) => $pq->where('name', 'like', "%{$search}%"));

                if (!empty($matchingStudentIds)) {
                    $q->orWhereIn('student_id', $matchingStudentIds);
                }
                if (!empty($matchingClassroomIds)) {
                    $q->orWhereIn('classroom_id', $matchingClassroomIds);
                }
            });
        }

        return $query;
    }

    /**
     * Prepare dropdown collections for Create / Edit form.
     */
    protected function getFormViewData(StudentWithdrawalRequest $requestModel): array
    {
        $locale = app()->getLocale();
        $nurseries = Nursery::with('translations')->orderBy('id')->get();
        $branches = NurseryBranch::with('translations')->orderBy('id')->get();

        $classroomNames = $this->loadClassroomNamesMap($locale);
        $classrooms = Classroom::orderBy('id')->get()->map(function (Classroom $c) use ($classroomNames) {
            return (object) [
                'id'         => $c->id,
                'nursery_id' => $c->nursery_id,
                'name'       => $classroomNames[$c->id] ?? ('#' . $c->id),
            ];
        });

        $parentIds = Student::whereNotNull('parent_id')->distinct()->pluck('parent_id')->all();
        if ($requestModel->parent_id && !in_array($requestModel->parent_id, $parentIds, true)) {
            $parentIds[] = $requestModel->parent_id;
        }

        $parents = User::whereIn('id', $parentIds)
            ->select('id', 'name', 'country_code', 'mobile', 'phone')
            ->orderBy('name')
            ->get();

        $students = collect();
        if ($requestModel->parent_id) {
            $studentNames = $this->loadStudentNamesMap($locale);
            $students = Student::where('parent_id', $requestModel->parent_id)
                ->orderBy('id', 'desc')
                ->get()
                ->map(fn (Student $s) => (object) [
                    'id'           => $s->id,
                    'name'         => $studentNames[$s->id] ?? ('#' . $s->id),
                    'nursery_id'   => $s->nursery_id,
                    'branch_id'    => $s->branch_id,
                    'classroom_id' => $s->classroom_id,
                    'civil_id'     => $s->civil_id,
                ]);
        }

        return compact('requestModel', 'nurseries', 'branches', 'classrooms', 'parents', 'students');
    }

    /**
     * Decode base64 PNG data URL and store under storage/app/public/withdrawal_signatures.
     */
    protected function saveSignatureBase64(?string $dataUrl, string $prefix): ?string
    {
        if (empty($dataUrl) || !str_starts_with($dataUrl, 'data:image/')) {
            return null;
        }

        $parts = explode(',', $dataUrl, 2);
        if (count($parts) !== 2) {
            return null;
        }

        $binary = base64_decode($parts[1], true);
        if ($binary === false) {
            return null;
        }

        $filename = now()->format('Y-m-d-H-i-s') . '-' . $prefix . '-' . Str::random(10) . '.png';
        $relativePath = 'withdrawal_signatures/' . $filename;
        Storage::disk('public')->put($relativePath, $binary);

        return $relativePath;
    }

    /**
     * Batch-load student names keyed by student_id for the active locale with fallback.
     */
    protected function loadStudentNamesMap(string $locale): array
    {
        $rows = DB::table('student_translations')
            ->select('student_id', 'locale', 'student_name')
            ->get();

        $map = [];
        foreach ($rows as $row) {
            if (!$row->student_id || !$row->student_name) {
                continue;
            }
            if (!isset($map[$row->student_id]) || $row->locale === $locale) {
                $map[$row->student_id] = $row->student_name;
            }
        }

        return $map;
    }

    /**
     * Batch-load classroom titles keyed by classroom_id for the active locale with fallback.
     */
    protected function loadClassroomNamesMap(string $locale): array
    {
        $rows = DB::table('classroom_translations')
            ->select('classroom_id', 'locale', 'title')
            ->get();

        $map = [];
        foreach ($rows as $row) {
            if (!$row->classroom_id || !$row->title) {
                continue;
            }
            if (!isset($map[$row->classroom_id]) || $row->locale === $locale) {
                $map[$row->classroom_id] = $row->title;
            }
        }

        return $map;
    }
}
