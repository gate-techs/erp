<?php

namespace Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\CostCenter;
use Modules\Accounting\Models\Entity;
use Modules\Accounting\Models\Journal;
use Modules\Accounting\Models\JournalEntry;
use Modules\Accounting\Models\PrepaidSchedule;
use Modules\Accounting\Services\PrepaidExpenseService;

class PrepaidExpenseController extends Controller
{
    public function __construct(
        protected PrepaidExpenseService $service
    ) {}

    public function index(Request $request): View
    {
        $entities = Entity::with('translations')->orderBy('id')->get();
        $selectedEntityId = (int) ($request->get('entity_id') ?: $entities->first()?->id);
        $selectedEntity = $entities->firstWhere('id', $selectedEntityId) ?? $entities->first();

        $schedules = collect();
        $accounts = collect();
        $journals = collect();
        $costCenters = collect();

        if ($selectedEntity) {
            $schedules = PrepaidSchedule::with(['lines', 'prepaidAccount.translations', 'expenseAccount.translations'])
                ->where('entity_id', $selectedEntity->id)
                ->orderByRaw("FIELD(status, 'active', 'completed', 'closed')")
                ->orderByDesc('id')
                ->get();

            $accounts = Account::with('translations')->where('entity_id', $selectedEntity->id)
                ->where('is_group', false)->where('is_active', true)->orderBy('code')->get();

            $journals = Journal::with('translations')->where('entity_id', $selectedEntity->id)
                ->where('is_active', true)->orderBy('code')->get();

            $costCenters = CostCenter::with('translations')->where('entity_id', $selectedEntity->id)
                ->active()->orderBy('code')->get();
        }

        // Prefill when coming from a journal entry ("جدولة" button)
        $prefill = [];
        if ($request->filled('source_entry')) {
            $source = JournalEntry::with('lines')->find((int) $request->get('source_entry'));
            $sourceLine = $source?->lines->firstWhere('id', (int) $request->get('source_line'));
            if ($source && $sourceLine) {
                $prefill = [
                    'source_journal_entry_id' => $source->id,
                    'source_entry_number' => $source->entry_number,
                    'name' => $sourceLine->description ?: $source->narration,
                    'prepaid_account_id' => $sourceLine->account_id,
                    'total_amount' => round((float) $sourceLine->debit, 3),
                    'start_date' => optional($source->entry_date)->toDateString(),
                ];
            }
        }

        // Amortization entries go to the general journal (GJ) by default
        $prefill['journal_id'] ??= ($journals->firstWhere('code', 'GJ')
            ?? $journals->first(fn ($j) => ($j->type?->value ?? $j->type) === 'general'))?->id;

        return view('accounting::prepaid-expenses.index', compact(
            'entities', 'selectedEntity', 'schedules', 'accounts', 'journals', 'costCenters', 'prefill'
        ));
    }

    public function show(int $id): View
    {
        $schedule = PrepaidSchedule::with([
            'lines.journalEntry', 'prepaidAccount.translations', 'expenseAccount.translations',
            'journal.translations', 'costCenter.translations', 'sourceEntry',
        ])->findOrFail($id);

        return view('accounting::prepaid-expenses.show', compact('schedule'));
    }

    public function store(Request $request, int $entityId): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'prepaid_account_id' => ['required', 'integer', Rule::exists('accounts', 'id')->where('entity_id', $entityId)],
            'expense_account_id' => ['required', 'integer', 'different:prepaid_account_id', Rule::exists('accounts', 'id')->where('entity_id', $entityId)],
            'journal_id' => ['required', 'integer', Rule::exists('journals', 'id')->where('entity_id', $entityId)],
            'cost_center_id' => ['nullable', 'integer', 'exists:accounting_cost_centers,id'],
            'source_journal_entry_id' => ['nullable', 'integer', 'exists:journal_entries,id'],
            'total_amount' => ['required', 'numeric', 'min:0.001'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'posting_timing' => ['nullable', 'in:start,end'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $data['entity_id'] = $entityId;

        ['schedule' => $schedule, 'results' => $results] = $this->service->create($data, auth()->id());

        $posted = collect($results)->where('state', 'posted')->count();
        $blocked = collect($results)->firstWhere('state', 'blocked');

        $redirect = redirect()->route('accounting.prepaid-expenses.show', $schedule->id)
            ->with('success', __('تم إنشاء الجدولة (:months قسط). اترحّل :posted قسط مستحق.', ['months' => $schedule->months, 'posted' => $posted]));

        return $blocked
            ? $redirect->with('error', __('القسط :seq ماترحّلش: :msg', ['seq' => $blocked['seq'], 'msg' => $blocked['message']]))
            : $redirect;
    }

    public function postDue(int $id): RedirectResponse
    {
        $schedule = PrepaidSchedule::findOrFail($id);
        $results = $this->service->postDue($schedule, now(), auth()->id());
        $blocked = collect($results)->firstWhere('state', 'blocked');

        $redirect = redirect()->route('accounting.prepaid-expenses.show', $id)
            ->with('success', __('اترحّل :n قسط.', ['n' => collect($results)->where('state', 'posted')->count()]));

        return $blocked
            ? $redirect->with('error', __('القسط :seq ماترحّلش: :msg', ['seq' => $blocked['seq'], 'msg' => $blocked['message']]))
            : $redirect;
    }

    public function close(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate(['close_date' => ['required', 'date']]);
        $schedule = PrepaidSchedule::findOrFail($id);

        $entry = $this->service->closeEarly($schedule, Carbon::parse($data['close_date']), auth()->id());

        return redirect()->route('accounting.prepaid-expenses.show', $id)
            ->with('success', $entry
                ? __('تم الإقفال المبكر وترحيل الرصيد المتبقي بالقيد :number.', ['number' => $entry->entry_number])
                : __('الجدولة اكتملت.'));
    }

    public function destroy(int $id): RedirectResponse
    {
        $schedule = PrepaidSchedule::findOrFail($id);
        $entityId = $schedule->entity_id;
        $this->service->delete($schedule);

        return redirect()->route('accounting.prepaid-expenses.index', ['entity_id' => $entityId])
            ->with('success', __('تم حذف الجدولة.'));
    }
}
