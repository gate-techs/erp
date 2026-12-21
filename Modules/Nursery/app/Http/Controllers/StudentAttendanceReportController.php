<?php

namespace Modules\Nursery\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Modules\Nursery\Models\Student;
use Modules\Nursery\Services\StudentService;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Yajra\DataTables\Facades\DataTables;

/**
 * تقارير حضور الطلاب: per-student present/absent totals over a date range.
 */
class StudentAttendanceReportController extends Controller
{
    public function __construct(
        protected StudentService $studentService
    ) {}

    public function index(): View
    {
        $lookups = $this->studentService->lookups();

        return view('nursery::attendance_report.index', [
            'nurseries'   => $lookups['nurseries'],
            'branches'    => $lookups['branches'],
            'classrooms'  => $lookups['classrooms'],
            'defaultFrom' => now()->subMonth()->toDateString(),
            'defaultTo'   => now()->toDateString(),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        [$from, $to] = $this->range($request);
        $lookups = $this->studentService->lookups();
        $nurseries = $lookups['nurseries']->keyBy('id');
        $branches = $lookups['branches']->keyBy('id');
        $logo = ParentController::defaultAvatar();
        $badge = fn (?string $text, string $color) => $text
            ? '<span class="badge bg-label-' . $color . '">' . e($text) . '</span>' : '<span class="text-muted">-</span>';
        $count = fn ($n, string $color) => '<span class="badge bg-label-' . $color . '">' . (int) $n . '</span>';

        return DataTables::eloquent($this->query($request, $from, $to))
            ->addIndexColumn()
            ->filter(function ($q) use ($request) {
                $search = trim((string) $request->input('search.value'));
                if ($search !== '') {
                    $this->studentService->applySearch($q, $search);
                }
            })
            ->addColumn('name_formatted', fn (Student $s) => '<div class="d-flex align-items-center gap-2">'
                . '<img src="' . e($logo) . '" class="rounded border bg-white" style="width:32px;height:32px;object-fit:contain;" alt="">'
                . '<span class="fw-medium text-heading">' . e($s->student_name ?: '#' . $s->id) . '</span></div>')
            ->addColumn('civil', fn (Student $s) => e($s->civil_id ?: '-'))
            ->addColumn('classroom_badge', fn (Student $s) => $badge($s->classroom_name, 'success'))
            ->addColumn('semester_badge', fn (Student $s) => $badge($s->semester_name, 'secondary'))
            ->addColumn('branch_badge', fn (Student $s) => $badge($branches[$s->branch_id]->name ?? null, 'danger'))
            ->addColumn('nursery_badge', fn (Student $s) => $badge($nurseries[$s->nursery_id]->name ?? null, 'dark'))
            ->addColumn('days_badge', fn (Student $s) => $count($s->days_count, 'info'))
            ->addColumn('present_badge', fn (Student $s) => $count($s->present_count, 'success'))
            ->addColumn('absent_badge', fn (Student $s) => $count($s->absent_count, 'danger'))
            ->addColumn('actions', fn (Student $s) => '<button type="button" class="btn btn-sm btn-icon btn-text-secondary rounded-pill btn-history" data-id="' . $s->id . '" data-name="' . e($s->student_name) . '" title="' . e(__('Attendance Log')) . '"><i class="icon-base bx bx-history"></i></button>')
            ->rawColumns(['name_formatted', 'classroom_badge', 'semester_badge', 'branch_badge', 'nursery_badge', 'days_badge', 'present_badge', 'absent_badge', 'actions'])
            ->toJson();
    }

    /**
     * Day-by-day attendance of one student in the range.
     */
    public function history(Request $request, int $id): JsonResponse
    {
        [$from, $to] = $this->range($request);

        $rows = DB::table('student_attendances')
            ->where('student_id', $id)
            ->whereNull('deleted_by')
            ->whereBetween('date', [$from, $to])
            ->orderByDesc('date')
            ->get(['date', 'status'])
            ->map(fn ($r) => [
                'date'   => Carbon::parse($r->date)->format('d-m-Y'),
                'day'    => Carbon::parse($r->date)->translatedFormat('l'),
                'status' => (int) $r->status,
            ]);

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function export(Request $request): StreamedResponse
    {
        [$from, $to] = $this->range($request);
        $query = $this->query($request, $from, $to)->orderByDesc('students.id');
        $lookups = $this->studentService->lookups();
        $nurseries = $lookups['nurseries']->keyBy('id');
        $branches = $lookups['branches']->keyBy('id');

        return response()->streamDownload(function () use ($query, $nurseries, $branches) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [__('ID'), __('Student Name'), __('Civil ID'), __('Class'), __('Semester'), __('Branch'), __('Nursery'), __('Number of Days'), __('Present'), __('Absent')]);
            $query->chunk(300, function ($rows) use ($out, $nurseries, $branches) {
                foreach ($rows as $s) {
                    fputcsv($out, [
                        $s->id, $s->student_name, $s->civil_id, $s->classroom_name, $s->semester_name,
                        $branches[$s->branch_id]->name ?? '', $nurseries[$s->nursery_id]->name ?? '',
                        (int) $s->days_count, (int) $s->present_count, (int) $s->absent_count,
                    ]);
                }
            });
            fclose($out);
        }, "attendance-{$from}-to-{$to}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    protected function query(Request $request, string $from, string $to): Builder
    {
        $filters = $request->only(['nursery_id', 'branch_id', 'classroom_id']);
        $base = fn () => DB::table('student_attendances')
            ->whereColumn('student_attendances.student_id', 'students.id')
            ->whereNull('student_attendances.deleted_by')
            ->whereBetween('student_attendances.date', [$from, $to]);

        return $this->studentService->getFilteredQuery($filters)
            ->selectSub($base()->selectRaw('COUNT(DISTINCT student_attendances.date)'), 'days_count')
            ->selectSub($base()->where('student_attendances.status', 1)->selectRaw('COUNT(DISTINCT student_attendances.date)'), 'present_count')
            ->selectSub($base()->where('student_attendances.status', 0)->selectRaw('COUNT(DISTINCT student_attendances.date)'), 'absent_count');
    }

    /**
     * @return array{0: string, 1: string}
     */
    protected function range(Request $request): array
    {
        $to = $request->date('date_to') ?? now();
        $from = $request->date('date_from') ?? $to->copy()->subMonth();
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        return [$from->toDateString(), $to->toDateString()];
    }
}
