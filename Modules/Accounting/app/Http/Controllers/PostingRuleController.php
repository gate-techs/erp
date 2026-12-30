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
use Modules\Accounting\Services\StudentBillingPostingService;
use Throwable;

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

        $ruleGroups = [];
        $suggestions = [];
        $accounts = collect();
        $journals = collect();
        $pending = ['ready' => 0, 'blocked' => 0, 'skipped' => 0, 'posted' => 0, 'total' => 0];

        if ($selectedEntity) {
            // Every module that drives automatic postings is loaded here, so the
            // accountant sees and edits one routing table for the whole system.
            $ruleGroups = $this->service->getRulesGroupedForEntity($selectedEntity->id);
            $suggestions = $this->service->suggestedRouting($selectedEntity->id);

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

            $pending = app(StudentBillingPostingService::class)->pendingCounts($selectedEntity->id);
        }

        $incompleteRuleIds = collect($ruleGroups)
            ->flatMap(fn (array $group) => $group['rules'])
            ->filter(fn ($rule) => $this->service->isIncomplete($rule))
            ->pluck('id');

        return view('accounting::posting-rules.index', compact(
            'entities',
            'selectedEntity',
            'ruleGroups',
            'suggestions',
            'incompleteRuleIds',
            'accounts',
            'journals',
            'pending'
        ));
    }

    /**
     * Manual run of the collection sweep, straight from the settings screen.
     * The scheduled command does the same thing every ten minutes.
     */
    public function run(int $entityId, StudentBillingPostingService $billing): RedirectResponse
    {
        $posted = 0;
        $blocked = 0;
        $skipped = 0;
        $warnings = [];

        foreach ($billing->pendingMovements($entityId, 'all', null, 500) as $movement) {
            if ($movement['state'] !== StudentBillingPostingService::STATE_READY) {
                continue;
            }

            try {
                $result = match ($movement['type']) {
                    StudentBillingPostingService::TYPE_FEES => $billing->postFeePayment($entityId, (int) $movement['id']),
                    StudentBillingPostingService::TYPE_PACKAGES => $billing->postPackageOrder($entityId, (int) $movement['id']),
                    StudentBillingPostingService::TYPE_PRODUCTS => $billing->postProductOrder($entityId, (int) $movement['id']),
                    default => $movement,
                };

                if ($result['state'] === StudentBillingPostingService::STATE_POSTED) {
                    $posted++;
                } else {
                    $skipped++;
                }

                foreach (($result['warnings'] ?? []) as $warning) {
                    $warnings[$warning] = true;
                }
            } catch (Throwable $e) {
                $blocked++;
                $warnings[$e->getMessage()] = true;
            }
        }

        $redirect = redirect()
            ->route('accounting.posting-rules.index', ['entity_id' => $entityId])
            ->with('routing_run', [
                'posted' => $posted,
                'blocked' => $blocked,
                'skipped' => $skipped,
                'warnings' => array_keys($warnings),
            ]);

        return $redirect;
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
            'rules.*.commission_account_id' => [
                'nullable',
                'integer',
                Rule::exists('accounts', 'id')->where(fn ($q) => $q->where('entity_id', $entityId)),
            ],
            'rules.*.commission_type' => [
                'nullable',
                Rule::in(['none', 'fixed', 'percentage']),
            ],
            'rules.*.commission_value' => [
                'nullable',
                'numeric',
                'min:0',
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
