<?php

namespace Modules\Accounting\Repositories;

use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Enums\JournalEntryStatus;
use Modules\Accounting\Enums\JournalEntryType;
use Modules\Accounting\Enums\JournalType;
use Modules\Accounting\Enums\VoucherType;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\Entity;
use Modules\Accounting\Models\FiscalYear;
use Modules\Accounting\Models\Journal;
use Modules\Accounting\Models\JournalEntry;
use Modules\Accounting\Models\PostingRule;
use Modules\Accounting\Repositories\Contracts\VoucherRepositoryInterface;
use Modules\Accounting\Support\LedgerParty;
use Modules\Inventory\Models\Supplier;
use Modules\Nursery\Models\Student;

class VoucherRepository implements VoucherRepositoryInterface
{
    private const DETAILS = ['lines.account.translations', 'lines.costCenter.translations', 'reversalEntry', 'creator', 'postedBy'];

    //--------------------------------------------------
    public function transaction(Closure $work): mixed
    {
        return DB::transaction($work);
    }

    //--------------------------------------------------
    public function page(VoucherType $type, array $filters, int $page): LengthAwarePaginator
    {
        return $this->vouchers($type, $filters)
            ->with(self::DETAILS)
            ->orderByDesc('journal_entries.entry_date')
            ->orderByDesc('journal_entries.id')
            ->paginate($filters['per_page'], ['journal_entries.*'], 'page', $page);
    }

    //--------------------------------------------------
    public function totals(VoucherType $type, array $filters): array
    {
        $sum = function (Builder $query): array {
            $total = $query->toBase()->selectRaw('COUNT(*) as vouchers, COALESCE(SUM(journal_entries.total_debit), 0) as amount')->first();

            return ['count' => (int) $total->vouchers, 'amount' => (float) $total->amount];
        };
        $inEffect = fn () => $this->vouchers($type, $filters)->posted()->whereDoesntHave('reversalEntry');
        $all = $sum($inEffect());
        $settlements = $sum($this->withoutMoney($inEffect(), $type));

        return [
            'money' => ['count' => $all['count'] - $settlements['count'], 'amount' => round($all['amount'] - $settlements['amount'], 3)],
            'settlements' => $settlements,
            'drafts' => $sum($this->vouchers($type, $filters)->draft()),
        ];
    }

    //--------------------------------------------------
    public function find(VoucherType $type, int $id): JournalEntry
    {
        return $this->ofType($type)
            ->with([...self::DETAILS, 'entity.translations', 'fiscalYear.translations'])
            ->findOrFail($id);
    }

    //--------------------------------------------------
    public function lock(VoucherType $type, int $id): JournalEntry
    {
        return $this->ofType($type)->with('lines')->lockForUpdate()->findOrFail($id);
    }

    //--------------------------------------------------
    public function entities(): Collection
    {
        return Entity::with('translations')->orderBy('id')->get();
    }

    //--------------------------------------------------
    public function cashAccounts(int $entityId): Collection
    {
        return $this->moneyAccountQuery()
            ->with('translations')
            ->where('entity_id', $entityId)
            ->where('is_active', true)
            ->where('is_group', false)
            ->orderBy('code')
            ->get();
    }

    //--------------------------------------------------
    public function moneyAccounts(?int $entityId): Collection
    {
        return $this->moneyAccountQuery()
            ->with('translations')
            ->where('is_group', false)
            ->when($entityId, fn ($query) => $query->where('entity_id', $entityId))
            ->orderBy('code')
            ->get()
            ->mapWithKeys(fn (Account $account) => [$account->id => "{$account->code} - {$account->name}"]);
    }

    //--------------------------------------------------
    public function isMoneyAccount(Account $account): bool
    {
        return collect($this->moneyPrefixes())->contains(fn (string $prefix) => str_starts_with($account->code, $prefix));
    }

    //--------------------------------------------------
    public function postingAccounts(int $entityId): Collection
    {
        return $this->accounts($entityId)->orderBy('code')->get();
    }

    //--------------------------------------------------
    public function refundAccounts(int $entityId): Collection
    {
        return $this->accounts($entityId)
            ->whereIn('code', config('accounting.vouchers.refund_accounts'))
            ->orderBy('code')
            ->get();
    }

    //--------------------------------------------------
    public function commissionRules(int $entityId): Collection
    {
        return PostingRule::query()
            ->where('entity_id', $entityId)
            ->where('is_active', true)
            ->whereIn('commission_type', ['fixed', 'percentage'])
            ->where('commission_value', '>', 0)
            ->whereNotNull('commission_account_id')
            ->whereNotNull('debit_account_id')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->unique('debit_account_id')
            ->keyBy('debit_account_id')
            ->toBase();
    }

    //--------------------------------------------------
    public function journal(int $entityId, VoucherType $type): ?Journal
    {
        return Journal::query()
            ->where('entity_id', $entityId)
            ->where('is_active', true)
            ->orderByRaw('CASE WHEN code = ? THEN 0 WHEN type = ? THEN 1 ELSE 2 END', [
                config("accounting.vouchers.journals.{$type->value}"), JournalType::GENERAL->value,
            ])
            ->orderBy('id')
            ->first();
    }

    //--------------------------------------------------
    public function isInOpenYear(int $entityId, string $date): bool
    {
        return FiscalYear::query()
            ->where('entity_id', $entityId)
            ->where('status', 'open')
            ->where('start_date', '<=', $date)
            ->where('end_date', '>=', $date)
            ->exists();
    }

    //--------------------------------------------------
    public function searchStudents(string $search, int $limit): Collection
    {
        $like = '%' . addcslashes($search, '\\%_') . '%';
        $byCode = DB::table('fee_payments as payment')
            ->join('student_semester_fees as fee', 'fee.id', '=', 'payment.student_semester_fee_id')
            ->where('payment.invoice_key', 'like', addcslashes($search, '\\%_') . '%')
            ->distinct()
            ->limit($limit)
            ->pluck('fee.student_id');

        $byName = DB::table('student_translations')
            ->where('student_name', 'like', $like)
            ->distinct()
            ->orderByDesc('student_id')
            ->limit($limit)
            ->pluck('student_id');

        $students = Student::query()
            ->where(fn ($query) => $query
                ->where('civil_id', 'like', $like)
                ->orWhereIn('id', $byCode)
                ->orWhereIn('id', $byName))
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->toBase();
        $codes = $this->studentCodes($students->pluck('id')->all());

        return $students->map(fn (Student $student) => (object) [
            'id' => $student->id,
            'code' => $codes[$student->id][0] ?? $student->civil_id,
            'name' => $student->name,
        ]);
    }

    //--------------------------------------------------
    public function student(int $id): ?object
    {
        $student = Student::withTrashed()->find($id);
        if (! $student) {
            return null;
        }
        $codes = $this->studentCodes([$id])[$id] ?? [];

        return (object) [
            'id' => $student->id,
            'codes' => $codes,
            'name' => $student->name,
            // The books know the students by their codes
            'party_name' => $codes[0] ?? $student->name,
        ];
    }

    //--------------------------------------------------
    /**
     * Codes of the old system. They are in the number of the fee document, and for some students in the civil ID.
     */
    public function studentCodes(array $studentIds): array
    {
        $codes = DB::table('fee_payments as payment')
            ->join('student_semester_fees as fee', 'fee.id', '=', 'payment.student_semester_fee_id')
            ->whereIn('fee.student_id', $studentIds)
            ->where('payment.invoice_key', 'like', 'S%-%')
            ->distinct()
            ->get(['fee.student_id', DB::raw("SUBSTRING_INDEX(payment.invoice_key, '-', 1) as code")])
            ->concat(DB::table('students')->whereIn('id', $studentIds)->where('civil_id', 'like', 'S%')->get(['id as student_id', 'civil_id as code']))
            ->filter(fn (object $row) => LedgerParty::isStudentCode($row->code));

        return $codes->groupBy('student_id')->map(fn (Collection $rows) => $rows->pluck('code')->unique()->values()->all())->all();
    }

    //--------------------------------------------------
    public function studentNames(array $codes): array
    {
        $codes = array_values(array_unique(array_filter($codes, LedgerParty::isStudentCode(...))));
        if (! $codes) {
            return [];
        }

        $ids = $this->studentIds($codes);
        $names = DB::table('student_translations')
            ->whereIn('student_id', array_unique($ids))
            ->orderByRaw('locale = ?', [app()->getLocale()])
            ->pluck('student_name', 'student_id');

        return array_filter(array_map(fn (int $id) => $names[$id] ?? null, $ids));
    }

    //--------------------------------------------------
    public function studentIds(array $codes): array
    {
        return DB::table('students')
            ->whereIn('civil_id', $codes)
            ->get(['id', 'civil_id as code'])
            ->concat(DB::table('fee_payments as payment')
                ->join('student_semester_fees as fee', 'fee.id', '=', 'payment.student_semester_fee_id')
                ->whereIn(DB::raw("SUBSTRING_INDEX(payment.invoice_key, '-', 1)"), $codes)
                ->distinct()
                ->get(['fee.student_id as id', DB::raw("SUBSTRING_INDEX(payment.invoice_key, '-', 1) as code")]))
            ->mapWithKeys(fn (object $row) => [$row->code => (int) $row->id])
            ->all();
    }

    //--------------------------------------------------
    /** @return string[] codes of the students with a name like this */
    private function codesOfNames(string $like): array
    {
        $ids = DB::table('student_translations')->where('student_name', 'like', $like)->distinct()->limit(200)->pluck('student_id')->all();

        return array_merge(...array_values($this->studentCodes($ids)) ?: [[]]);
    }

    //--------------------------------------------------
    public function suppliers(int $entityId): Collection
    {
        return Supplier::query()->active()->where('entity_id', $entityId)->orderBy('name')->get(['id', 'code', 'name']);
    }

    //--------------------------------------------------
    public function supplier(int $entityId, int $id): ?Supplier
    {
        return Supplier::query()->where('entity_id', $entityId)->find($id);
    }

    //--------------------------------------------------
    public function lastCostCenterOf(string $partnerType, int $partnerId, array $names): ?int
    {
        return $this->linesOf($partnerType, $partnerId, $names)
            ->whereNotNull('line.cost_center_id')
            ->orderByDesc('line.id')
            ->value('line.cost_center_id');
    }

    //--------------------------------------------------
    public function lastCostCenterId(int $entityId): ?int
    {
        $latest = DB::table('journal_entries')->where('entity_id', $entityId)->orderByDesc('id')->limit(100)->pluck('id');

        return DB::table('journal_entry_lines')
            ->whereIn('journal_entry_id', $latest)
            ->whereNotNull('cost_center_id')
            ->orderByDesc('id')
            ->value('cost_center_id');
    }

    //--------------------------------------------------
    public function balanceOf(string $partnerType, int $partnerId, array $names, int $accountId): float
    {
        return round((float) $this->linesOf($partnerType, $partnerId, $names)
            ->where('line.account_id', $accountId)
            ->sum(DB::raw('line.debit - line.credit')), 3);
    }

    //--------------------------------------------------
    public function refundedTo(int $studentId, array $names): float
    {
        return round((float) $this->linesOf(LedgerParty::PARTNER_TYPES[LedgerParty::STUDENT], $studentId, $names)
            ->where('entry.entry_type', JournalEntryType::PAYMENT->value)
            ->whereNotExists(fn ($reversal) => $reversal->from('journal_entries as reversal')
                ->whereColumn('reversal.reversed_entry_id', 'entry.id')
                ->whereNull('reversal.deleted_at'))
            ->sum('line.debit'), 3);
    }

    //--------------------------------------------------
    public function movementsOf(int $studentId, array $codes, int $accountId): Collection
    {
        $receipts = Journal::query()->where('code', config('accounting.vouchers.journals.receipt'))->pluck('id')->all();

        return $this->linesOf(LedgerParty::PARTNER_TYPES[LedgerParty::STUDENT], $studentId, $codes)
            ->where('line.account_id', $accountId)
            ->orderBy('entry.entry_date')
            ->orderBy('line.id')
            ->get(['line.debit', 'line.credit', 'line.description', 'entry.reference', 'entry.narration', 'entry.entry_date', 'entry.is_reversal', 'entry.entry_type', 'entry.journal_id'])
            ->each(function (object $line) use ($receipts) {
                $line->is_receipt = $line->entry_type === JournalEntryType::RECEIPT->value
                    || ($line->entry_type === JournalEntryType::MANUAL->value && in_array($line->journal_id, $receipts, true));
            });
    }

    //--------------------------------------------------
    /** Posted lines of a party: by its id, and in the old books by its name or code only. */
    private function linesOf(string $partnerType, int $partnerId, array $names): \Illuminate\Database\Query\Builder
    {
        return DB::table('journal_entry_lines as line')
            ->join('journal_entries as entry', 'entry.id', '=', 'line.journal_entry_id')
            ->whereNull('entry.deleted_at')
            ->where('entry.status', JournalEntryStatus::POSTED->value)
            ->where(fn ($either) => $either
                ->where(fn ($line) => $line->where('line.partner_type', $partnerType)->where('line.partner_id', $partnerId))
                ->orWhere(fn ($old) => $old->whereNull('line.partner_type')->whereIn('line.partner_name', $names)));
    }

    //--------------------------------------------------
    private function vouchers(VoucherType $type, array $filters): Builder
    {
        $query = $this->ofType($type)
            ->when($filters['entity_id'], fn ($query, $id) => $query->where('journal_entries.entity_id', $id))
            ->when($filters['from_date'], fn ($query, $date) => $query->where('journal_entries.entry_date', '>=', $date))
            ->when($filters['to_date'], fn ($query, $date) => $query->where('journal_entries.entry_date', '<=', $date))
            ->when($filters['cost_center_id'], fn ($query, $id) => $query->whereHas('lines', fn ($line) => $line->where('cost_center_id', $id)))
            ->when($filters['money_account_id'], fn ($query, $id) => $query->whereHas('lines', fn ($line) => $line->where('account_id', $id)->where($type->moneySide(), '>', 0)))
            ->when($filters['search'] !== '', fn ($query) => $query->whereIntegerInRaw('journal_entries.id', $this->idsOfSearch($filters['search'])));

        match ($filters['status']) {
            'draft' => $query->draft(),
            'posted' => $query->posted()->whereDoesntHave('reversalEntry'),
            'reversed' => $query->whereHas('reversalEntry'),
            default => null,
        };

        match ($filters['kind']) {
            'money' => $query->whereHas('lines', fn ($line) => $this->onMoney($line, $type)),
            'settlement' => $this->withoutMoney($query, $type),
            default => null,
        };

        return $query;
    }

    //--------------------------------------------------
    /** The books of the old system hold their vouchers as plain entries, so the journal tells what they are. */
    private function ofType(VoucherType $type): Builder
    {
        return JournalEntry::query()
            ->where('journal_entries.is_reversal', false)
            ->where(fn ($either) => $either
                ->where('journal_entries.entry_type', $type->entryType())
                ->orWhere(fn ($old) => $old
                    ->where('journal_entries.entry_type', JournalEntryType::MANUAL)
                    ->whereIn('journal_entries.journal_id', Journal::query()->select('id')->where('code', config("accounting.vouchers.journals.{$type->value}")))));
    }

    //--------------------------------------------------
    /**
     * Entries with this number, reference or party. Each is read from its own index: together in one query
     * they would read every voucher with its lines.
     *
     * @return int[]
     */
    private function idsOfSearch(string $search): array
    {
        return once(function () use ($search) {
            $like = '%' . addcslashes($search, '\\%_') . '%';
            // The entries of a student have the code only
            $codes = $this->codesOfNames($like);
            $ids = fn (string $column) => DB::table('journal_entries')->where($column, 'like', $like)->pluck('id');

            return $ids('entry_number')
                ->concat($ids('reference'))
                ->concat(DB::table('journal_entry_lines')
                    ->where(fn ($line) => $line->where('partner_name', 'like', $like)->orWhereIn('partner_name', $codes))
                    ->distinct()
                    ->pluck('journal_entry_id'))
                ->unique()
                ->all();
        });
    }

    //--------------------------------------------------
    private function withoutMoney(Builder $query, VoucherType $type): Builder
    {
        return $query->whereDoesntHave('lines', fn ($line) => $this->onMoney($line, $type));
    }

    //--------------------------------------------------
    private function onMoney(Builder $line, VoucherType $type): Builder
    {
        return $line->where($type->moneySide(), '>', 0)
            ->whereIntegerInRaw('account_id', once(fn () => $this->moneyAccountQuery()->pluck('id')->all()));
    }

    //--------------------------------------------------
    private function moneyAccountQuery(): Builder
    {
        return Account::query()->where(function ($query) {
            foreach ($this->moneyPrefixes() as $prefix) {
                $query->orWhere('code', 'like', "{$prefix}%");
            }
        });
    }

    //--------------------------------------------------
    /** @return string[] */
    private function moneyPrefixes(): array
    {
        return config('accounting.vouchers.money_prefixes');
    }

    //--------------------------------------------------
    private function accounts(int $entityId): Builder
    {
        return Account::query()->with('translations')->where('entity_id', $entityId)->where('is_group', false)->where('is_active', true);
    }
}
