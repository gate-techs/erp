<?php

namespace Modules\Nursery\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Nursery\Services\ParentService;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Yajra\DataTables\Facades\DataTables;

class ParentController extends Controller
{
    /** Country codes offered in the phone field. */
    public const COUNTRY_CODES = [
        '+965' => '🇰🇼', '+966' => '🇸🇦', '+971' => '🇦🇪', '+973' => '🇧🇭',
        '+974' => '🇶🇦', '+968' => '🇴🇲', '+20'  => '🇪🇬', '+962' => '🇯🇴',
    ];

    public function __construct(
        protected ParentService $parentService
    ) {}

    public function index(): View
    {
        $nurseries = $this->parentService->getNurseries();
        $branches = $this->parentService->getBranches();
        $totalCount = $this->parentService->getFilteredQuery()->count();
        $countryCodes = self::COUNTRY_CODES;
        $defaultAvatar = self::defaultAvatar();

        return view('nursery::parents.index', compact('nurseries', 'branches', 'totalCount', 'countryCodes', 'defaultAvatar'));
    }

    public function data(Request $request): JsonResponse
    {
        $query = $this->parentService->getFilteredQuery($this->filters($request));
        $nurseries = $this->parentService->getNurseries()->keyBy('id');
        $branches = $this->parentService->getBranches()->keyBy('id');
        $defaultAvatar = self::defaultAvatar();

        return DataTables::eloquent($query)
            ->addIndexColumn()
            ->filter(function ($q) use ($request) {
                $search = trim((string) $request->input('search.value'));
                if ($search !== '') {
                    $q->where(function ($w) use ($search) {
                        $w->where('users.name', 'like', "%{$search}%")
                            ->orWhere('users.email', 'like', "%{$search}%")
                            ->orWhere('users.mobile', 'like', "%{$search}%");
                    });
                }
            })
            ->addColumn('name_formatted', function (User $u) use ($defaultAvatar) {
                $avatar = $u->avatar ? $u->avatar_url : $defaultAvatar;
                $img = '<img src="' . e($avatar) . '" class="rounded-circle border bg-white" style="width:34px;height:34px;object-fit:contain;" alt="">';

                return '<div class="d-flex align-items-center gap-2">' . $img . '<span class="fw-medium text-heading">' . e($u->name) . '</span></div>';
            })
            ->addColumn('phone_formatted', fn (User $u) => $u->mobile
                ? '<span class="badge bg-label-secondary" dir="ltr">' . e(trim($u->country_code . ' ' . $u->mobile)) . '</span>'
                : '-')
            ->addColumn('students_badge', fn (User $u) => '<span class="badge bg-label-info">' . (int) $u->students_count . '</span>')
            ->addColumn('branch_badge', fn (User $u) => isset($branches[$u->branch_id])
                ? '<span class="badge bg-label-danger">' . e($branches[$u->branch_id]->name) . '</span>' : '-')
            ->addColumn('nursery_badge', fn (User $u) => isset($nurseries[$u->nursery_id])
                ? '<span class="badge bg-label-primary">' . e($nurseries[$u->nursery_id]->name) . '</span>' : '-')
            ->addColumn('date_formatted', fn (User $u) => $u->created_at?->format('d-m-Y') ?? '-')
            ->addColumn('status_badge', function (User $u) {
                $label = $u->status ? __('Active') : __('Inactive');
                $class = $u->status ? 'bg-label-success' : 'bg-label-secondary';
                $attr = auth()->user()->can('academic.guardians.toggle-status')
                    ? ' role="button" class="badge ' . $class . ' btn-toggle-parent-status" data-id="' . $u->id . '"'
                    : ' class="badge ' . $class . '"';

                return '<span' . $attr . '>' . $label . '</span>';
            })
            ->addColumn('creator', fn (User $u) => e($u->creator_name ?: '-'))
            ->addColumn('actions', function (User $u) {
                $html = '<div class="d-flex justify-content-center gap-1">';
                if ($u->mobile) {
                    $wa = ltrim($u->country_code . $u->mobile, '+');
                    $html .= '<a href="https://wa.me/' . e($wa) . '" target="_blank" class="btn btn-sm btn-icon btn-text-success" title="WhatsApp"><i class="icon-base bx bxl-whatsapp"></i></a>';
                }
                if (auth()->user()->can('academic.guardians.edit')) {
                    $html .= '<button type="button" class="btn btn-sm btn-icon btn-text-primary btn-edit-parent" data-id="' . $u->id . '" title="' . e(__('Edit')) . '"><i class="icon-base bx bx-edit"></i></button>';
                }
                if (auth()->user()->can('academic.guardians.delete')) {
                    $html .= '<button type="button" class="btn btn-sm btn-icon btn-text-danger btn-delete-parent" data-id="' . $u->id . '" title="' . e(__('Delete')) . '"><i class="icon-base bx bx-trash"></i></button>';
                }

                return $html . '</div>';
            })
            ->rawColumns(['name_formatted', 'phone_formatted', 'students_badge', 'branch_badge', 'nursery_badge', 'status_badge', 'actions'])
            ->toJson();
    }

    public function branches(Request $request): JsonResponse
    {
        $nurseryId = $request->filled('nursery_id') ? (int) $request->input('nursery_id') : null;

        return response()->json(
            $this->parentService->getBranches($nurseryId)->map(fn ($b) => ['id' => $b->id, 'name' => $b->name])->values()
        );
    }

    public function show(int $id): JsonResponse
    {
        $parent = $this->findOrFail($id);

        return response()->json(['success' => true, 'data' => [
            'id'           => $parent->id,
            'name'         => $parent->name,
            'email'        => $parent->email,
            'country_code' => $parent->country_code ?: '+965',
            'mobile'       => $parent->mobile,
            'nursery_id'   => $parent->nursery_id,
            'branch_id'    => $parent->branch_id,
            'status'       => (int) $parent->status,
            'avatar_url'   => $parent->avatar ? $parent->avatar_url : null,
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $this->parentService->create($data, auth()->id());

        return response()->json(['success' => true, 'message' => __('Parent added successfully.')]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $parent = $this->findOrFail($id);
        $data = $this->validated($request, $parent->id);
        $this->parentService->update($parent, $data, auth()->id());

        return response()->json(['success' => true, 'message' => __('Parent updated successfully.')]);
    }

    public function destroy(int $id): JsonResponse
    {
        try {
            $this->parentService->delete($this->findOrFail($id), auth()->id());
        } catch (Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true, 'message' => __('Parent deleted successfully.')]);
    }

    public function toggleStatus(int $id): JsonResponse
    {
        $this->parentService->toggleStatus($this->findOrFail($id));

        return response()->json(['success' => true, 'message' => __('Status updated successfully.')]);
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->parentService->getFilteredQuery($this->filters($request))->orderByDesc('users.id');
        $nurseries = $this->parentService->getNurseries()->keyBy('id');
        $branches = $this->parentService->getBranches()->keyBy('id');

        return response()->streamDownload(function () use ($query, $nurseries, $branches) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [__('ID'), __('Name'), __('Email'), __('Phone'), __('Students Count'), __('Branch'), __('Nursery'), __('Date'), __('Status'), __('Added By')]);
            $query->chunk(500, function ($rows) use ($out, $nurseries, $branches) {
                foreach ($rows as $u) {
                    fputcsv($out, [
                        $u->id, $u->name, $u->email, trim($u->country_code . ' ' . $u->mobile), (int) $u->students_count,
                        $branches[$u->branch_id]->name ?? '', $nurseries[$u->nursery_id]->name ?? '',
                        $u->created_at?->format('d-m-Y'), $u->status ? __('Active') : __('Inactive'), $u->creator_name,
                    ]);
                }
            });
            fclose($out);
        }, 'parents-' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array<string, mixed>
     */
    protected function filters(Request $request): array
    {
        return $request->only(['nursery_id', 'branch_id', 'status', 'date_from', 'date_to']);
    }

    /**
     * @return array<string, mixed>
     */
    protected function validated(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'avatar'       => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'nursery_id'   => ['required', 'integer', 'exists:nurseries,id'],
            'branch_id'    => ['required', 'integer', Rule::exists('nursery_branches', 'id')->where('nursery_id', $request->input('nursery_id'))],
            'name'         => ['required', 'string', 'max:191'],
            'email'        => ['required', 'email', 'max:191', Rule::unique('users', 'email')->ignore($ignoreId)->whereNull('deleted_at')],
            'country_code' => ['required', 'regex:/^\+\d{1,4}$/'],
            'mobile'       => ['required', 'regex:/^[0-9 ]{6,15}$/'],
            'password'     => [$ignoreId ? 'nullable' : 'required', 'string', 'min:6', 'max:100'],
            'status'       => ['required', 'in:0,1'],
        ], [], [
            'nursery_id' => __('Nursery'), 'branch_id' => __('Branch'), 'name' => __('Name'),
            'email' => __('Email'), 'mobile' => __('Phone Number'), 'password' => __('Password'),
        ]);
    }

    /** Parents without a photo show the site logo. */
    public static function defaultAvatar(): string
    {
        try {
            $logo = \Modules\Settings\Models\Setting::instance()?->logo_url;
        } catch (\Throwable) {
            $logo = null;
        }

        return $logo ?: asset('assets/img/illustrations/astro-logo.png');
    }

    protected function findOrFail(int $id): User
    {
        $parent = $this->parentService->find($id);
        abort_if(! $parent, 404);

        return $parent;
    }
}
