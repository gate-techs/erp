<?php

namespace Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\Entity;
use Modules\Accounting\Models\Journal;
use Modules\Accounting\Models\RecurringEntry;
use Modules\Accounting\Services\PostingRuleService;

class RecurringEntryController extends Controller
{
    public function __construct(
        protected PostingRuleService $postingRules
    ) {}

    public function index(Request $request): View
    {
        $entities = Entity::with('translations')->orderBy('id')->get();
        $selectedEntityId = (int) ($request->get('entity_id') ?: $entities->first()?->id);
        $selectedEntity = $entities->firstWhere('id', $selectedEntityId) ?? $entities->first();

        $entries = collect();
        $accounts = collect();
        $journals = collect();
        $rules = collect();
        $editing = null;

        if ($selectedEntity) {
            $entries = RecurringEntry::where('entity_id', $selectedEntity->id)
                ->orderByDesc('is_active')
                ->orderBy('next_run_date')
                ->get();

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

            $rules = collect($this->postingRules->getRulesGroupedForEntity($selectedEntity->id))
                ->flatMap(fn ($group) => $group['rules'])
                ->filter(fn ($rule) => $rule->debit_account_id && $rule->credit_account_id && $rule->journal_id);

            if ($request->filled('edit')) {
                $editing = RecurringEntry::where('entity_id', $selectedEntity->id)->find((int) $request->get('edit'));
            }
        }

        return view('accounting::recurring-entries.index', compact(
            'entities',
            'selectedEntity',
            'entries',
            'accounts',
            'journals',
            'rules',
            'editing'
        ));
    }

    public function store(Request $request, int $entityId): RedirectResponse
    {
        $data = $this->validated($request, $entityId);
        $data['entity_id'] = $entityId;
        $data['created_by'] = auth()->id();
        $data['updated_by'] = auth()->id();
        $data['next_run_date'] = $data['next_run_date'] ?? $data['start_date'];

        RecurringEntry::create($data);

        return redirect()
            ->route('accounting.recurring-entries.index', ['entity_id' => $entityId])
            ->with('success', __('تم إضافة القيد المتكرر.'));
    }

    public function update(Request $request, int $entityId, int $id): RedirectResponse
    {
        $entry = RecurringEntry::where('entity_id', $entityId)->findOrFail($id);
        $data = $this->validated($request, $entityId);
        $data['updated_by'] = auth()->id();

        $entry->update($data);

        return redirect()
            ->route('accounting.recurring-entries.index', ['entity_id' => $entityId])
            ->with('success', __('تم تعديل القيد المتكرر.'));
    }

    public function toggle(int $entityId, int $id): RedirectResponse
    {
        $entry = RecurringEntry::where('entity_id', $entityId)->findOrFail($id);

        $entry->update([
            'is_active' => !$entry->is_active,
            'updated_by' => auth()->id(),
        ]);

        return redirect()
            ->route('accounting.recurring-entries.index', ['entity_id' => $entityId])
            ->with('success', $entry->is_active ? __('تم تفعيل القيد المتكرر.') : __('تم إيقاف القيد المتكرر.'));
    }

    public function destroy(int $entityId, int $id): RedirectResponse
    {
        $entry = RecurringEntry::where('entity_id', $entityId)->findOrFail($id);
        $entry->delete();

        return redirect()
            ->route('accounting.recurring-entries.index', ['entity_id' => $entityId])
            ->with('success', __('تم حذف القيد المتكرر.'));
    }

    protected function validated(Request $request, int $entityId): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'narration' => ['nullable', 'string', 'max:191'],
            'rule_key' => ['nullable', 'string', 'max:60'],
            'debit_account_id' => ['nullable', 'integer', 'exists:accounts,id'],
            'credit_account_id' => ['nullable', 'integer', 'exists:accounts,id'],
            'journal_id' => ['nullable', 'integer', 'exists:journals,id'],
            'amount' => ['required', 'numeric', 'min:0.001'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'day_of_month' => ['nullable', 'integer', 'min:1', 'max:28'],
            'auto_post' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['auto_post'] = $request->boolean('auto_post');
        $validated['is_active'] = $request->boolean('is_active');
        $validated['day_of_month'] = (int) ($validated['day_of_month'] ?? 1);
        $validated['frequency'] = 'monthly';

        if (empty($validated['rule_key'])) {
            $validated['rule_key'] = null;
        }

        return $validated;
    }
}
