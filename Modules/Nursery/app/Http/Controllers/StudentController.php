<?php

namespace Modules\Nursery\Http\Controllers;

use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Nursery\Models\Student;
use Modules\Nursery\Models\StudentDocument;
use Modules\Nursery\Services\StudentService;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Yajra\DataTables\Facades\DataTables;

class StudentController extends Controller
{
    public function __construct(
        protected StudentService $studentService
    ) {}

    public function index(): View
    {
        $lookups = $this->studentService->lookups();
        $totalCount = $this->studentService->getFilteredQuery()->count();
        $diseases = StudentService::DISEASES;
        $defaultAvatar = ParentController::defaultAvatar();

        return view('nursery::students.index', array_merge($lookups, compact('totalCount', 'diseases', 'defaultAvatar')));
    }

    public function data(Request $request): JsonResponse
    {
        $query = $this->studentService->getFilteredQuery($this->filters($request));
        $nurseries = $this->studentService->lookups()['nurseries']->keyBy('id');
        $branches = $this->studentService->lookups()['branches']->keyBy('id');
        $defaultAvatar = ParentController::defaultAvatar();
        $badge = fn (?string $text, string $color) => $text
            ? '<span class="badge bg-label-' . $color . '">' . e($text) . '</span>' : '<span class="text-muted">-</span>';

        return DataTables::eloquent($query)
            ->addIndexColumn()
            ->filter(function ($q) use ($request) {
                $search = trim((string) $request->input('search.value'));
                if ($search !== '') {
                    $this->studentService->applySearch($q, $search);
                }
            })
            ->addColumn('name_formatted', fn (Student $s) => '<div class="d-flex align-items-center gap-2">'
                . '<img src="' . e($defaultAvatar) . '" class="rounded-circle border bg-white" style="width:32px;height:32px;object-fit:contain;" alt="">'
                . '<span class="fw-medium text-heading">' . e($s->student_name ?: '#' . $s->id) . '</span></div>')
            ->addColumn('parent', fn (Student $s) => e($s->parent_name ?: '-'))
            ->addColumn('stage_badge', fn (Student $s) => $badge($s->stage_name, 'info'))
            ->addColumn('classroom_badge', fn (Student $s) => $badge($s->classroom_name, 'success'))
            ->addColumn('semester_badge', fn (Student $s) => $badge($s->semester_name, 'secondary'))
            ->addColumn('branch_badge', fn (Student $s) => $badge($branches[$s->branch_id]->name ?? null, 'danger'))
            ->addColumn('nursery_badge', fn (Student $s) => $badge($nurseries[$s->nursery_id]->name ?? null, 'primary'))
            ->addColumn('date_formatted', fn (Student $s) => $s->created_at?->format('d-m-Y') ?? '-')
            ->addColumn('status_badge', fn (Student $s) => (int) $s->status === StudentService::STATUS_APPROVED
                ? '<span class="badge bg-label-dark">' . e(__('Enrollment Approved')) . '</span>'
                : '<span class="badge bg-label-warning">' . e(__('Under Review')) . '</span>')
            ->addColumn('documents_badge', function (Student $s) {
                $p = min(100, (int) $s->documents_percent);
                if (! $s->documents_count) {
                    return '';
                }
                $color = $p >= 100 ? 'success' : 'secondary';

                return '<span class="badge bg-label-' . $color . '">' . $p . '%</span>';
            })
            ->addColumn('creator', fn (Student $s) => e($s->creator_name ?: '-'))
            ->addColumn('actions', function (Student $s) {
                $required = $this->studentService->requiredDocumentTypes()->count();

                return '<a href="' . route('academic.students.documents', $s->id) . '" class="btn btn-sm btn-icon btn-text-secondary rounded-pill" data-bs-toggle="tooltip" title="'
                    . e(__('Attachments') . ' ' . (int) $s->documents_count . '/' . $required) . '"><i class="icon-base bx bx-clipboard"></i></a>';
            })
            ->rawColumns(['name_formatted', 'stage_badge', 'classroom_badge', 'semester_badge', 'branch_badge', 'nursery_badge', 'status_badge', 'documents_badge', 'actions'])
            ->toJson();
    }

    public function show(int $id): JsonResponse
    {
        $student = $this->findOrFail($id);
        $tr = $this->studentService->translations($id);

        return response()->json(['success' => true, 'data' => [
            'id'              => $student->id,
            'student_name_ar' => $tr['ar']->student_name ?? '',
            'student_name_en' => $tr['en']->student_name ?? '',
            'nursery_id'      => $student->nursery_id,
            'branch_id'       => $student->branch_id,
            'parent_id'       => $student->parent_id,
            'stage_id'        => $student->stage_id,
            'classroom_id'    => $student->classroom_id,
            'semester_id'     => $student->semester_id,
            'status'          => (int) $student->status,
        ]]);
    }

    public function quickUpdate(Request $request, int $id): JsonResponse
    {
        $student = $this->findOrFail($id);
        $data = $request->validate([
            'student_name_ar' => ['required', 'string', 'max:191'],
            'student_name_en' => ['nullable', 'string', 'max:191'],
            'nursery_id'      => ['required', 'integer', 'exists:nurseries,id'],
            'branch_id'       => ['required', 'integer', 'exists:nursery_branches,id'],
            'parent_id'       => ['required', 'integer', 'exists:users,id'],
            'stage_id'        => ['nullable', 'integer', 'exists:stages,id'],
            'classroom_id'    => ['nullable', 'integer', 'exists:classrooms,id'],
            'semester_id'     => ['nullable', 'integer', 'exists:semesters,id'],
            'status'          => ['required', 'in:1,2'],
        ], [], [
            'student_name_ar' => __('Student Name'), 'nursery_id' => __('Nursery'), 'branch_id' => __('Branch'),
            'parent_id' => __('Parent'),
        ]);

        $this->studentService->quickUpdate($student, $data, auth()->id());

        return response()->json(['success' => true, 'message' => __('Student updated successfully.')]);
    }

    public function destroy(int $id): JsonResponse
    {
        $this->studentService->delete($this->findOrFail($id), auth()->id());

        return response()->json(['success' => true, 'message' => __('Student deleted successfully.')]);
    }

    public function attendance(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['status' => ['required', 'in:0,1']]);
        $this->studentService->setAttendance($this->findOrFail($id), (int) $data['status'], auth()->id());

        return response()->json(['success' => true, 'message' => __('Attendance saved.')]);
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->studentService->getFilteredQuery($this->filters($request))->orderByDesc('students.id');
        $lookups = $this->studentService->lookups();
        $nurseries = $lookups['nurseries']->keyBy('id');
        $branches = $lookups['branches']->keyBy('id');

        return response()->streamDownload(function () use ($query, $nurseries, $branches) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [__('ID'), __('Student Name'), __('Parent'), __('Stage'), __('Class'), __('Semester'), __('Branch'), __('Nursery'), __('Civil ID'), __('Birth Date'), __('Date'), __('Status'), __('Documents'), __('Added By')]);
            $query->chunk(300, function ($rows) use ($out, $nurseries, $branches) {
                foreach ($rows as $s) {
                    fputcsv($out, [
                        $s->id, $s->student_name, $s->parent_name, $s->stage_name, $s->classroom_name, $s->semester_name,
                        $branches[$s->branch_id]->name ?? '', $nurseries[$s->nursery_id]->name ?? '', $s->civil_id, $s->birth_date,
                        $s->created_at?->format('d-m-Y'),
                        (int) $s->status === StudentService::STATUS_APPROVED ? __('Enrollment Approved') : __('Under Review'),
                        min(100, (int) $s->documents_percent) . '%', $s->creator_name,
                    ]);
                }
            });
            fclose($out);
        }, 'students-' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // ------------------------------------------------------------------
    // Printables
    // ------------------------------------------------------------------

    public function print(int $id): View
    {
        return view('nursery::students.print', $this->printData($id));
    }

    public function card(int $id): View
    {
        return view('nursery::students.card', $this->printData($id));
    }

    // ------------------------------------------------------------------
    // Documents
    // ------------------------------------------------------------------

    public function documents(int $id): View
    {
        $student = $this->findOrFail($id);
        $documents = $this->studentService->documentsFor($id);

        return view('nursery::students.documents', compact('student', 'documents'));
    }

    public function uploadDocument(Request $request, int $id): JsonResponse
    {
        $this->findOrFail($id);
        $data = $request->validate([
            'document_type_id' => ['required', 'integer', 'exists:student_document_types,id'],
            'file'             => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
        ]);
        $this->studentService->uploadDocument($id, (int) $data['document_type_id'], $data['file'], auth()->id());

        return response()->json(['success' => true, 'message' => __('File uploaded successfully.')]);
    }

    public function reviewDocument(Request $request, int $id, int $documentId): JsonResponse
    {
        $doc = $this->findDocument($id, $documentId);
        $data = $request->validate([
            'status' => ['required', 'in:approved,rejected'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $this->studentService->reviewDocument($doc, $data['status'], $data['reason'] ?? null, auth()->id());
        } catch (Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true, 'message' => __('Document updated successfully.')]);
    }

    public function documentExpiry(Request $request, int $id, int $documentId): JsonResponse
    {
        $doc = $this->findDocument($id, $documentId);
        $data = $request->validate(['expiry_date' => ['nullable', 'date']]);
        $doc->update(['expiry_date' => $data['expiry_date'] ?? null]);

        return response()->json(['success' => true, 'message' => __('Expiry date saved.')]);
    }

    public function deleteDocument(int $id, int $documentId): JsonResponse
    {
        $this->studentService->deleteDocument($this->findDocument($id, $documentId));

        return response()->json(['success' => true, 'message' => __('File deleted successfully.')]);
    }

    // ------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    protected function printData(int $id): array
    {
        $student = $this->findOrFail($id);
        $lookups = $this->studentService->lookups();

        return [
            'student'       => $student,
            'tr'            => $this->studentService->translations($id),
            'nursery'       => $lookups['nurseries']->firstWhere('id', $student->nursery_id),
            'branch'        => $lookups['branches']->firstWhere('id', $student->branch_id),
            'parent'        => \App\Models\User::find($student->parent_id),
            'diseases'      => $this->studentService->diseasesFor($id),
            'logo'          => ParentController::defaultAvatar(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function filters(Request $request): array
    {
        return $request->only(['nursery_id', 'branch_id', 'parent_id', 'classroom_id', 'stage_id', 'semester_id', 'status', 'disease']);
    }

    protected function findOrFail(int $id): Student
    {
        $student = $this->studentService->find($id);
        abort_if(! $student, 404);

        return $student;
    }

    protected function findDocument(int $studentId, int $documentId): StudentDocument
    {
        return StudentDocument::where('student_id', $studentId)->findOrFail($documentId);
    }
}
