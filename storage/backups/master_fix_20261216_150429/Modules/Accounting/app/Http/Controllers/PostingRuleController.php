<?php

namespace Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\Entity;
use Modules\Accounting\Models\Journal;
use Modules\Accounting\Services\PostingRuleService;

class PostingRuleController extends Controller
{
    public function __construct(
        protected PostingRuleService $service
    ) {}

    public function index(Request $request): View
    {
        $entities = Entity::with('translations')->orderBy('id')->get();
        $selectedEntityId = (int) ($request->get('entity_id') ?: $entities->first()?->id);
        $selectedEntity = $entities->firstWhere('id', $selectedEntityId) ?? $entities->first();

        $purchaseRules = collect();
        $accounts = collect();
        $journals = collect();

        if ($selectedEntity) {
            $purchaseRules = $this->service->getRulesForEntity($selectedEntity->id, 'purchases');
            $accounts = Account::with('translations')
                ->where('entity_id', $selectedEntity->id)
                ->posting()
                ->active()
                ->orderBy('code')
                ->get();
            $journals = Journal::with('translations')
                ->where('entity_id', $selectedEntity->id)
                ->where('is_active', true)
                ->orderBy('code')
                ->get();
        }

        return view('accounting::posting-rules.index', compact(
            'entities',
            'selectedEntity',
            'purchaseRules',
            'accounts',
            'journals'
        ));
    }

    public function update(Request $request, int $entityId): RedirectResponse
    {
        $request->validate([
            'rules' => ['required', 'array'],
            'rules.*.debit_account_id' => [
                'nullable',
                'integer',
                Rule::exists('accounts', 'id')->where(fn ($q) => $q->where('entity_id', $entityId)),
            ],
            'rules.*.credit_account_id' => [
                'nullable',
                'integer',
                Rule::exists('accounts', 'id')->where(fn ($q) => $q->where('entity_id', $entityId)),
            ],
            'rules.*.journal_id' => [
                'nullable',
                'integer',
                Rule::exists('journals', 'id')->where(fn ($q) => $q->where('entity_id', $entityId)),
            ],
        ]);

        $this->service->bulkUpdate($entityId, $request->input('rules', []), auth()->id());

        return redirect()
            ->route('accounting.posting-rules.index', ['entity_id' => $entityId])
            ->with('success', __('Account routing settings saved successfully.'));
    }
}
