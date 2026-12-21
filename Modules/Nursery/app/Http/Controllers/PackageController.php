<?php

namespace Modules\Nursery\Http\Controllers;

use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Nursery\Http\Requests\StorePackageRequest;
use Modules\Nursery\Http\Requests\UpdatePackageRequest;
use Modules\Nursery\Models\Package;
use Modules\Nursery\Services\PackageService;
use Yajra\DataTables\Facades\DataTables;

class PackageController extends Controller
{
    public function __construct(
        protected PackageService $packageService
    ) {}

    public function index(): View
    {
        abort_if(!auth()->user()->can('nursery.packages.view'), 403);

        $nurseries = $this->packageService->getNurseries();
        $totalCount = Package::count();

        return view('nursery::packages.index', compact('nurseries', 'totalCount'));
    }

    public function data(Request $request): JsonResponse
    {
        abort_if(!auth()->user()->can('nursery.packages.view'), 403);

        $query = $this->packageService->getFilteredQuery([
            'nursery_id' => $request->input('nursery_id'),
            'status'     => $request->input('status'),
            'search'     => $request->input('search.value'),
        ]);

        $locale = app()->getLocale();

        return DataTables::eloquent($query)
            ->addIndexColumn()
            ->addColumn('title_formatted', function (Package $item) use ($locale) {
                $title = $item->translate($locale)?->title
                    ?? $item->translate('ar')?->title
                    ?? $item->translate('en')?->title
                    ?? '-';

                return '<span class="fw-medium text-heading">' . e($title) . '</span>';
            })
            ->addColumn('nursery_badge', function (Package $item) {
                if (!$item->nursery) {
                    return '<span class="text-muted">-</span>';
                }
                return '<span class="badge bg-label-primary fw-semibold px-3 py-2">' . e($item->nursery->name) . '</span>';
            })
            ->addColumn('price_formatted', fn (Package $item) => '<span class="fw-semibold text-heading">' . number_format((float) $item->price, 2) . '</span>')
            ->addColumn('discount_formatted', fn (Package $item) => '<span class="text-danger">' . number_format((float) $item->discount, 2) . '</span>')
            ->addColumn('total_price_formatted', fn (Package $item) => '<span class="badge bg-label-success fw-semibold px-3 py-2">' . number_format((float) $item->total_price, 2) . '</span>')
            ->addColumn('date_formatted', fn (Package $item) => $item->created_at ? $item->created_at->format('d-m-Y') : '-')
            ->addColumn('status_badge', function (Package $item) {
                $canToggle = auth()->user()->can('nursery.packages.toggle-status');
                $cls = $item->status ? 'bg-label-success' : 'bg-label-danger';
                $label = $item->status ? __('Active') : __('Inactive');

                if ($canToggle) {
                    return '<button type="button" class="badge border-0 ' . $cls . ' fw-semibold px-3 py-2 btn-toggle-package-status" data-id="' . $item->id . '" style="cursor:pointer;">' . $label . '</button>';
                }
                return '<span class="badge ' . $cls . ' fw-semibold px-3 py-2">' . $label . '</span>';
            })
            ->addColumn('actions', function (Package $item) use ($locale) {
                $user = auth()->user();
                $title = $item->translate($locale)?->title ?? $item->translate('ar')?->title ?? ('#' . $item->id);
                $buttons = '';

                if ($user->can('nursery.packages.view')) {
                    $buttons .= '<button type="button" class="btn btn-icon btn-sm btn-text-secondary rounded-pill btn-view-package" data-id="' . $item->id . '" title="' . __('View') . '">
                        <i class="icon-base bx bx-show font-18"></i>
                    </button>';
                }

                if ($user->can('nursery.packages.edit')) {
                    $buttons .= '<a href="' . route('packages.edit', $item->id) . '" class="btn btn-icon btn-sm btn-text-secondary rounded-pill" title="' . __('Edit') . '">
                        <i class="icon-base bx bx-edit font-18"></i>
                    </a>';
                }

                if ($user->can('nursery.packages.delete')) {
                    $buttons .= '<button type="button" class="btn btn-icon btn-sm btn-text-danger rounded-pill btn-delete-package" data-id="' . $item->id . '" data-name="' . e($title) . '" title="' . __('Delete') . '">
                        <i class="icon-base bx bx-trash font-18"></i>
                    </button>';
                }

                return $buttons ? '<div class="d-inline-flex align-items-center gap-1">' . $buttons . '</div>' : '-';
            })
            ->rawColumns(['title_formatted', 'nursery_badge', 'price_formatted', 'discount_formatted', 'total_price_formatted', 'status_badge', 'actions'])
            ->make(true);
    }

    public function create(): View
    {
        abort_if(!auth()->user()->can('nursery.packages.create'), 403);

        $nurseries = $this->packageService->getNurseries();

        return view('nursery::packages.create', compact('nurseries'));
    }

    public function store(StorePackageRequest $request): RedirectResponse
    {
        $this->packageService->create($request->validated(), auth()->id());

        return redirect()
            ->route('packages.index')
            ->with('success', __('Package created successfully.'));
    }

    public function show(Package $package): JsonResponse
    {
        abort_if(!auth()->user()->can('nursery.packages.view'), 403);

        $package->load(['translations', 'nursery.translations']);

        return response()->json([
            'success' => true,
            'data'    => [
                'id'          => $package->id,
                'title_ar'    => $package->translate('ar')?->title ?? '',
                'title_en'    => $package->translate('en')?->title ?? '',
                'body_ar'     => $package->translate('ar')?->body ?? '',
                'body_en'     => $package->translate('en')?->body ?? '',
                'nursery'     => $package->nursery?->name ?? '-',
                'price'       => number_format((float) $package->price, 2),
                'discount'    => number_format((float) $package->discount, 2),
                'total_price' => number_format((float) $package->total_price, 2),
                'features'    => $package->features ?? [],
                'videos'      => $package->videos ?? [],
                'status'      => $package->status ? __('Active') : __('Inactive'),
            ],
        ]);
    }

    public function edit(Package $package): View
    {
        abort_if(!auth()->user()->can('nursery.packages.edit'), 403);

        $package->load(['translations', 'nursery.translations']);
        $nurseries = $this->packageService->getNurseries();

        return view('nursery::packages.edit', compact('package', 'nurseries'));
    }

    public function update(UpdatePackageRequest $request, Package $package): RedirectResponse
    {
        $this->packageService->update($package->id, $request->validated(), auth()->id());

        return redirect()
            ->route('packages.index')
            ->with('success', __('Package updated successfully.'));
    }

    public function destroy(Package $package): JsonResponse
    {
        abort_if(!auth()->user()->can('nursery.packages.delete'), 403);

        try {
            $this->packageService->delete($package->id, auth()->id());

            return response()->json([
                'success' => true,
                'message' => __('Package deleted successfully.'),
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function toggleStatus(int $id): JsonResponse
    {
        abort_if(!auth()->user()->can('nursery.packages.toggle-status'), 403);

        try {
            $package = $this->packageService->toggleStatus($id);

            return response()->json([
                'success' => true,
                'message' => __('Status updated successfully.'),
                'status'  => $package->status ? 1 : 0,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }
}
