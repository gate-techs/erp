<?php

namespace Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Accounting\Enums\AccountType;
use Modules\Accounting\Enums\RecognitionExecutionMode;
use Modules\Accounting\Enums\RecognitionMethod;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\CostCenter;
use Modules\Accounting\Models\DeferredRevenueRule;
use Modules\Accounting\Models\DeferredRevenueRun;
use Modules\Accounting\Models\Entity;
use Modules\Accounting\Models\Journal;
use Modules\Accounting\Services\DeferredRevenueRecognitionService;

class DeferredRevenueController extends Controller
{
    public function __construct(
        protected DeferredRevenueRecognitionService $service
    ) {}

    public function index(Request $request): View
    {
        $entities = Entity::with('translations')->orderBy('id')->get();
        $selectedEntityId = (int) ($request->get('entity_id') ?: $entities->first()?->id);
        $selectedEntity = $entities->firstWhere('id', $selectedEntityId) ?? $entities->first();

        $rules = collect();
        $runs = collect();
        $liabilityAccounts = collect();
        $incomeAccounts = collect();
        $journals = collect();
        $costCenters = collect();
        $stats = [
            'active_rules' => 0,
            'total_deferred_balance' => 0.0,
            'recognized_this_year' => 0.0,
            'next_recognition_date' => null,
        ];

        if ($selectedEntity) {
            // Auto-initialize default rules (2105 -> 4101) once if entity has no rules yet
            if (!DeferredRevenueRule::withTrashed()->forEntity($selectedEntity->id)->exists()) {
                $this->service->seedDefaultRulesForEntity($selectedEntity->id, auth()->id());
            }

            $rules = DeferredRevenueRule::with([
                'deferredAccount.translations',
                'revenueAccount.translations',
                'journal.translations',
                'costCenter.translations',
            ])
                ->forEntity($selectedEntity->id)
                ->orderBy('recognition_month')
                ->orderBy('recognition_day')
                ->orderBy('id')
                ->get();

            // Attach live deferred balance & next run date for each rule
            $today = now()->startOfDay();
            $nextDates = [];
            foreach ($rules as $rule) {
                $balance = $this->service->getAvailableDeferredBalance($rule, $today);
                $rule->live_deferred_balance = $balance;
                $rule->next_recognition_date = $rule->getNextRecognitionDate($today);

                if ($rule->is_active) {
                    $stats['active_rules']++;
                    $stats['total_deferred_balance'] += $balance;
                    $nextDates[] = $rule->next_recognition_date;
                }
            }

            if (!empty($nextDates)) {
                usort($nextDates, fn (Carbon $a, Carbon $b) => $a->timestamp <=> $b->timestamp);
                $stats['next_recognition_date'] = $nextDates[0]->format('Y-m-d');
            }

            $stats['recognized_this_year'] = (float) DeferredRevenueRun::where('entity_id', $selectedEntity->id)
                ->whereIn('status', ['draft', 'posted'])
                ->whereYear('recognition_date', now()->year)
                ->sum('recognized_amount');

            $runs = DeferredRevenueRun::with(['rule', 'journalEntry', 'executor'])
                ->where('entity_id', $selectedEntity->id)
                ->latest('recognition_date')
                ->latest('id')
                ->limit(50)
                ->get();

            $liabilityAccounts = Account::with('translations')
                ->where('entity_id', $selectedEntity->id)
                ->where('account_type', AccountType::LIABILITY->value)
                ->posting()
                ->active()
                ->orderBy('code')
                ->get();

            $incomeAccounts = Account::with('translations')
                ->where('entity_id', $selectedEntity->id)
                ->where('account_type', AccountType::INCOME->value)
                ->posting()
                ->active()
                ->orderBy('code')
                ->get();

            $journals = Journal::with('translations')
                ->where('entity_id', $selectedEntity->id)
                ->where('is_active', true)
                ->orderBy('code')
                ->get();

            $costCenters = CostCenter::with('translations')
                ->where('entity_id', $selectedEntity->id)
                ->active()
                ->orderBy('code')
                ->get();
        }

        return view('accounting::deferred-revenues.index', compact(
            'entities',
            'selectedEntity',
            'rules',
            'runs',
            'liabilityAccounts',
            'incomeAccounts',
            'journals',
            'costCenters',
            'stats'
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateRule($request);
        $validated['installment_months'] = $validated['recognition_method'] === RecognitionMethod::MONTHLY->value
            ? max(2, (int) ($validated['installment_months'] ?? 12))
            : 1;
        $validated['is_active'] = $request->boolean('is_active', true);
        $validated['created_by'] = auth()->id();
        $validated['updated_by'] = auth()->id();

        DeferredRevenueRule::create($validated);

        return redirect()
            ->route('accounting.deferred-revenues.index', ['entity_id' => $validated['entity_id']])
            ->with('success', __('Deferred revenue recognition rule created successfully.'));
    }

    public function update(Request $request, DeferredRevenueRule $deferredRevenue): RedirectResponse
    {
        $validated = $this->validateRule($request, $deferredRevenue->entity_id);
        $validated['installment_months'] = $validated['recognition_method'] === RecognitionMethod::MONTHLY->value
            ? max(2, (int) ($validated['installment_months'] ?? 12))
            : 1;
        $validated['is_active'] = $request->boolean('is_active', true);
        $validated['updated_by'] = auth()->id();

        $deferredRevenue->update($validated);

        return redirect()
            ->route('accounting.deferred-revenues.index', ['entity_id' => $deferredRevenue->entity_id])
            ->with('success', __('Deferred revenue recognition rule updated successfully.'));
    }

    public function destroy(DeferredRevenueRule $deferredRevenue): RedirectResponse
    {
        $entityId = $deferredRevenue->entity_id;
        $deferredRevenue->delete();

        return redirect()
            ->route('accounting.deferred-revenues.index', ['entity_id' => $entityId])
            ->with('success', __('Deferred revenue recognition rule deleted successfully.'));
    }

    public function toggleStatus(DeferredRevenueRule $deferredRevenue): RedirectResponse
    {
        $deferredRevenue->update([
            'is_active' => !$deferredRevenue->is_active,
            'updated_by' => auth()->id(),
        ]);

        return redirect()
            ->route('accounting.deferred-revenues.index', ['entity_id' => $deferredRevenue->entity_id])
            ->with('success', __('Rule status updated successfully.'));
    }

    public function preview(Request $request, DeferredRevenueRule $deferredRevenue): JsonResponse
    {
        $deferredRevenue->loadMissing(['deferredAccount.translations', 'revenueAccount.translations']);
        $date = $request->filled('recognition_date')
            ? Carbon::parse($request->input('recognition_date'))
            : now();

        $preview = $this->service->previewRule($deferredRevenue, $date);

        return response()->json([
            'success' => true,
            'data' => $preview,
        ]);
    }

    public function execute(Request $request, DeferredRevenueRule $deferredRevenue): RedirectResponse
    {
        $request->validate([
            'recognition_date' => ['nullable', 'date'],
        ]);

        $date = $request->filled('recognition_date')
            ? Carbon::parse($request->input('recognition_date'))
            : now();

        try {
            $run = $this->service->executeRule($deferredRevenue, $date, 'manual', auth()->id());

            $msg = $run->status === 'posted'
                ? __('Deferred revenue recognized and journal entry posted successfully (:amount).', ['amount' => number_format((float) $run->recognized_amount, 3)])
                : __('Draft journal entry created for review (:amount).', ['amount' => number_format((float) $run->recognized_amount, 3)]);

            return redirect()
                ->route('accounting.deferred-revenues.index', ['entity_id' => $deferredRevenue->entity_id])
                ->with('success', $msg);
        } catch (ValidationException $e) {
            return redirect()
                ->route('accounting.deferred-revenues.index', ['entity_id' => $deferredRevenue->entity_id])
                ->withErrors($e->errors());
        }
    }

    public function runDue(Request $request): RedirectResponse
    {
        $request->validate([
            'entity_id' => ['required', 'integer', 'exists:entities,id'],
            'recognition_date' => ['nullable', 'date'],
            'ignore_schedule' => ['nullable', 'boolean'],
        ]);

        $entityId = (int) $request->input('entity_id');
        $date = $request->filled('recognition_date')
            ? Carbon::parse($request->input('recognition_date'))
            : now();
        $ignoreSchedule = $request->boolean('ignore_schedule', false);

        $summary = $this->service->runDueRules($date, $entityId, 'manual', auth()->id(), $ignoreSchedule);

        $message = __('Recognition run finished: :processed converted, :skipped skipped, :failed failed.', [
            'processed' => $summary['processed'],
            'skipped' => $summary['skipped'],
            'failed' => $summary['failed'],
        ]);

        return redirect()
            ->route('accounting.deferred-revenues.index', ['entity_id' => $entityId])
            ->with($summary['failed'] > 0 ? 'warning' : 'success', $message);
    }

    public function seedDefaults(Request $request): RedirectResponse
    {
        $request->validate([
            'entity_id' => ['required', 'integer', 'exists:entities,id'],
        ]);

        $entityId = (int) $request->input('entity_id');
        $created = $this->service->seedDefaultRulesForEntity($entityId, auth()->id());

        $message = $created > 0
            ? __('Loaded :count default deferred revenue rules (01-09).', ['count' => $created])
            : __('Default deferred revenue rules are already configured or matching accounts (2105 / 4101) were not found.');

        return redirect()
            ->route('accounting.deferred-revenues.index', ['entity_id' => $entityId])
            ->with('success', $message);
    }

    protected function validateRule(Request $request, ?int $fixedEntityId = null): array
    {
        $entityId = $fixedEntityId ?? (int) $request->input('entity_id');

        return $request->validate([
            'entity_id' => $fixedEntityId ? ['nullable'] : ['required', 'integer', 'exists:entities,id'],
            'name' => ['required', 'string', 'max:191'],
            'deferred_account_id' => [
                'required',
                'integer',
                Rule::exists('accounts', 'id')->where(fn ($q) => $q->where('entity_id', $entityId)),
                'different:revenue_account_id',
            ],
            'revenue_account_id' => [
                'required',
                'integer',
                Rule::exists('accounts', 'id')->where(fn ($q) => $q->where('entity_id', $entityId)),
            ],
            'journal_id' => [
                'nullable',
                'integer',
                Rule::exists('journals', 'id')->where(fn ($q) => $q->where('entity_id', $entityId)),
            ],
            'cost_center_id' => [
                'nullable',
                'integer',
                Rule::exists('accounting_cost_centers', 'id')->where(fn ($q) => $q->where('entity_id', $entityId)),
            ],
            'recognition_month' => ['required', 'integer', 'min:1', 'max:12'],
            'recognition_day' => ['required', 'integer', 'min:1', 'max:31'],
            'recognition_method' => ['required', Rule::in(RecognitionMethod::values())],
            'installment_months' => ['nullable', 'integer', 'min:1', 'max:60'],
            'execution_mode' => ['required', Rule::in(RecognitionExecutionMode::values())],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
    }
}
