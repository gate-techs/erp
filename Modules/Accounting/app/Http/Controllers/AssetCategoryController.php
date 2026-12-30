<?php

namespace Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Accounting\Models\AssetCategory;
use Modules\Accounting\Services\AssetCategoryService;

class AssetCategoryController extends Controller
{
    public function __construct(
        protected AssetCategoryService $service
    ) {}

    public function index(): View
    {
        return view('accounting::fixed-assets.categories.index', ['categories' => $this->service->all()]);
    }

    public function create(): View
    {
        return $this->form(null);
    }

    public function edit(int $category): View
    {
        return $this->form($this->service->find($category));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->service->save(null, $this->validated($request));

        return redirect()->route('accounting.fixed-assets.categories.index')->with('success', __('The asset category was saved.'));
    }

    public function update(Request $request, int $category): RedirectResponse
    {
        $this->service->save($this->service->find($category), $this->validated($request));

        return redirect()->route('accounting.fixed-assets.categories.index')->with('success', __('The asset category was saved.'));
    }

    public function destroy(int $category): RedirectResponse
    {
        $this->service->delete($this->service->find($category));

        return redirect()->route('accounting.fixed-assets.categories.index')->with('success', __('The asset category was deleted.'));
    }

    private function form(?AssetCategory $category): View
    {
        return view('accounting::fixed-assets.categories.form', [
            'category' => $category,
            'entities' => $this->service->formEntities(),
        ]);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name_ar' => ['required', 'string', 'max:150'],
            'name_en' => ['required', 'string', 'max:150'],
            'useful_life_months' => ['required', 'integer', 'min:1', 'max:600'],
            'accounts' => ['nullable', 'array'],
            'accounts.*' => ['array'],
            'accounts.*.*' => ['nullable', 'integer'],
        ]);
    }
}
