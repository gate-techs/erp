<?php

namespace Modules\Nursery\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Nursery\Services\EventService;
use Modules\Nursery\Services\StudentService;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Yajra\DataTables\Facades\DataTables;

class EventController extends Controller
{
    public function __construct(
        protected EventService $eventService,
        protected StudentService $studentService
    ) {}

    public function index(): View
    {
        $lookups = $this->studentService->lookups();

        return view('nursery::events.index', [
            'nurseries'  => $lookups['nurseries'],
            'branches'   => $lookups['branches'],
            'classrooms' => $lookups['classrooms'],
            'eventTypes' => $this->eventService->eventTypes(),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $query = $this->eventService->query($this->filters($request));
        $nurseries = $this->studentService->lookups()['nurseries']->keyBy('id');
        $user = auth()->user();
        $canEdit = $user->can('academic.events.edit');
        $canDelete = $user->can('academic.events.delete');
        $links = null;
        $badges = function ($items, string $color) {
            if (! $items || $items->isEmpty()) {
                return '<span class="text-muted">-</span>';
            }

            return $items->map(fn ($i) => '<span class="badge bg-label-' . $color . ' me-1">' . e($i->name ?: '#' . $i->id) . '</span>')->implode('');
        };

        return DataTables::query($query)
            ->addIndexColumn()
            ->filter(function ($q) use ($request) {
                $search = trim((string) $request->input('search.value'));
                if ($search !== '') {
                    $q->whereExists(fn ($x) => $x->from('event_translations')->whereColumn('event_translations.event_id', 'events.id')
                        ->where('event_translations.title', 'like', "%{$search}%"));
                }
            })
            ->addColumn('title_formatted', fn ($e) => '<span class="fw-medium text-heading">' . e($e->title ?: '#' . $e->id) . '</span>'
                . ($e->attachment ? ' <a href="' . e(asset('storage/' . $e->attachment)) . '" target="_blank" title="' . e(__('Attachment')) . '"><i class="icon-base bx bx-paperclip"></i></a>' : ''))
            ->addColumn('type_badge', fn ($e) => $e->type_name ? '<span class="badge bg-label-info">' . e($e->type_name) . '</span>' : '-')
            ->addColumn('price_formatted', fn ($e) => (float) $e->price > 0 ? number_format((float) $e->price, 3) : '<span class="badge bg-label-success">' . e(__('Free')) . '</span>')
            ->addColumn('students_formatted', fn ($e) => '<button type="button" class="btn btn-sm btn-label-primary rounded-pill btn-event-students" data-id="' . $e->id . '" data-title="' . e($e->title) . '">'
                . (int) $e->approved_count . ' / ' . (int) $e->students_count . '</button>')
            ->addColumn('classrooms_formatted', function ($e) use (&$links, $query, $badges) {
                return $badges($this->linksFor($links, $query)['classrooms']->get($e->id), 'success');
            })
            ->addColumn('branches_formatted', function ($e) use (&$links, $query, $badges) {
                return $badges($this->linksFor($links, $query)['branches']->get($e->id), 'danger');
            })
            ->addColumn('nursery_badge', fn ($e) => isset($nurseries[$e->nursery_id]) ? '<span class="badge bg-label-dark">' . e($nurseries[$e->nursery_id]->name) . '</span>' : '-')
            ->addColumn('from_formatted', fn ($e) => $e->from ? date('d-m-Y', strtotime($e->from)) : '-')
            ->addColumn('to_formatted', fn ($e) => $e->to ? date('d-m-Y', strtotime($e->to)) : '-')
            ->addColumn('status_badge', function ($e) use ($canEdit) {
                $label = $e->status ? __('Active') : __('Inactive');
                $class = $e->status ? 'bg-label-success' : 'bg-label-secondary';

                return $canEdit
                    ? '<span role="button" class="badge ' . $class . ' btn-toggle-event" data-id="' . $e->id . '">' . $label . '</span>'
                    : '<span class="badge ' . $class . '">' . $label . '</span>';
            })
            ->addColumn('actions', function ($e) use ($canEdit, $canDelete) {
                $html = '<div class="d-flex justify-content-center gap-1">';
                if ($canEdit) {
                    $html .= '<button type="button" class="btn btn-sm btn-icon btn-text-primary btn-edit-event" data-id="' . $e->id . '" title="' . e(__('Edit')) . '"><i class="icon-base bx bx-edit"></i></button>';
                }
                if ($canDelete) {
                    $html .= '<button type="button" class="btn btn-sm btn-icon btn-text-danger btn-delete-event" data-id="' . $e->id . '" title="' . e(__('Delete')) . '"><i class="icon-base bx bx-trash"></i></button>';
                }

                return $html . '</div>';
            })
            ->rawColumns(['title_formatted', 'type_badge', 'price_formatted', 'students_formatted', 'classrooms_formatted', 'branches_formatted', 'nursery_badge', 'status_badge', 'actions'])
            ->toJson();
    }

    public function show(int $id): JsonResponse
    {
        $event = $this->findOrFail($id);
        $tr = $this->eventService->translations($id);
        $links = $this->eventService->links([$id]);

        return response()->json(['success' => true, 'data' => [
            'id'             => $event->id,
            'event_type_id'  => $event->event_type_id,
            'nursery_id'     => $event->nursery_id,
            'branch_ids'     => ($links['branches']->get($id) ?? collect())->pluck('id'),
            'classroom_ids'  => ($links['classrooms']->get($id) ?? collect())->pluck('id'),
            'title_ar'       => $tr['ar']->title ?? '',
            'title_en'       => $tr['en']->title ?? '',
            'body_ar'        => $tr['ar']->body ?? '',
            'body_en'        => $tr['en']->body ?? '',
            'from'           => $event->from,
            'to'             => $event->to,
            'price'          => (float) $event->price,
            'status'         => (int) $event->status,
            'attachment_url' => $event->attachment ? asset('storage/' . $event->attachment) : null,
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->eventService->save(null, $this->validated($request), auth()->id());

        return response()->json(['success' => true, 'message' => __('Event added successfully.')]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $this->findOrFail($id);
        $this->eventService->save($id, $this->validated($request), auth()->id());

        return response()->json(['success' => true, 'message' => __('Event updated successfully.')]);
    }

    public function destroy(int $id): JsonResponse
    {
        $this->findOrFail($id);
        $this->eventService->delete($id, auth()->id());

        return response()->json(['success' => true, 'message' => __('Event deleted successfully.')]);
    }

    public function toggleStatus(int $id): JsonResponse
    {
        $this->findOrFail($id);
        $this->eventService->toggleStatus($id);

        return response()->json(['success' => true, 'message' => __('Status updated successfully.')]);
    }

    public function students(int $id): JsonResponse
    {
        $this->findOrFail($id);

        return response()->json(['success' => true, 'data' => $this->eventService->students($id)]);
    }

    public function approveStudent(Request $request, int $id, int $registrationId): JsonResponse
    {
        $this->findOrFail($id);
        $data = $request->validate(['approved' => ['required', 'boolean']]);
        $this->eventService->setApproval($id, $registrationId, (bool) $data['approved']);

        return response()->json(['success' => true, 'message' => __('Saved successfully.')]);
    }

    public function export(Request $request): StreamedResponse
    {
        $rows = $this->eventService->query($this->filters($request))->orderByDesc('events.id')->get();
        $links = $this->eventService->links($rows->pluck('id')->all());
        $nurseries = $this->studentService->lookups()['nurseries']->keyBy('id');

        return response()->streamDownload(function () use ($rows, $links, $nurseries) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [__('ID'), __('Event Name'), __('Event Type'), __('Price'), __('Approved / Students'), __('Classes'), __('Branches'), __('Nursery'), __('From'), __('To'), __('Status')]);
            foreach ($rows as $e) {
                fputcsv($out, [
                    $e->id, $e->title, $e->type_name, $e->price, (int) $e->approved_count . ' / ' . (int) $e->students_count,
                    ($links['classrooms']->get($e->id) ?? collect())->pluck('name')->implode('، '),
                    ($links['branches']->get($e->id) ?? collect())->pluck('name')->implode('، '),
                    $nurseries[$e->nursery_id]->name ?? '', $e->from, $e->to, $e->status ? __('Active') : __('Inactive'),
                ]);
            }
            fclose($out);
        }, 'events-' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Branch/classroom names for the filtered events, loaded once per request.
     *
     * @return array{branches: \Illuminate\Support\Collection, classrooms: \Illuminate\Support\Collection}
     */
    protected function linksFor(?array &$links, $query): array
    {
        return $links ??= $this->eventService->links((clone $query)->pluck('events.id')->all());
    }
    /**
     * @return array<string, mixed>
     */
    protected function filters(Request $request): array
    {
        return $request->only(['nursery_id', 'status', 'date_from', 'date_to']);
    }

    /**
     * @return array<string, mixed>
     */
    protected function validated(Request $request): array
    {
        return $request->validate([
            'attachment'        => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
            'remove_attachment' => ['nullable', 'boolean'],
            'nursery_id'        => ['required', 'integer', 'exists:nurseries,id'],
            'branch_ids'        => ['nullable', 'array'],
            'branch_ids.*'      => ['integer', 'exists:nursery_branches,id'],
            'classroom_ids'     => ['nullable', 'array'],
            'classroom_ids.*'   => ['integer', 'exists:classrooms,id'],
            'event_type_id'     => ['required', 'integer', \Illuminate\Validation\Rule::in($this->eventService->eventTypes()->pluck('id')->all())],
            'title_en'          => ['required', 'string', 'max:191'],
            'title_ar'          => ['required', 'string', 'max:191'],
            'body_en'           => ['nullable', 'string'],
            'body_ar'           => ['nullable', 'string'],
            'from'              => ['required', 'date'],
            'to'                => ['required', 'date', 'after_or_equal:from'],
            'price'             => ['nullable', 'numeric', 'min:0'],
            'status'            => ['required', 'in:0,1'],
        ], [], [
            'nursery_id' => __('Nursery'), 'event_type_id' => __('Event Type'),
            'title_en' => __('Event Name') . ' [English]', 'title_ar' => __('Event Name') . ' [Arabic]',
            'from' => __('From'), 'to' => __('To'), 'price' => __('Price'), 'attachment' => __('Attachment'),
        ]);
    }

    protected function findOrFail(int $id): object
    {
        $event = $this->eventService->find($id);
        abort_if(! $event, 404);

        return $event;
    }
}
