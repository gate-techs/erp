<?php

namespace Modules\Accounting\Services;

use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Modules\Accounting\Repositories\Contracts\CostCenterRepositoryInterface;
use Modules\Accounting\Repositories\Contracts\RegistrationFormRepositoryInterface;
use Modules\Accounting\Repositories\Contracts\VoucherRepositoryInterface;
use Modules\Accounting\Support\StudentFeeDocument;

/**
 * Registration forms: what each form is charged, its discount, what was paid and what is left,
 * for the registration fee and the tuition fee. Read from the books, nothing is written here.
 */
class RegistrationFormsReportService
{
    public const STATUS_FULL = 'full';
    public const STATUS_PARTIAL = 'partial';
    public const STATUS_NONE = 'none';
    public const STATUS_EXEMPT = 'exempt';
    public const STATUS_NOT_POSTED = 'not_posted';
    public const STATUS_CANCELLED = 'cancelled';

    private const PER_PAGE = 50;

    /** Seconds the forms are kept between two filters. A changed entry gives them another key at once. */
    private const KEPT_FOR = 600;

    /** Differences below this are rounding. */
    private const ROUNDING = 0.0005;

    private ?string $version = null;

    //--------------------------------------------------
    public function __construct(
        protected RegistrationFormRepositoryInterface $forms,
        protected CostCenterRepositoryInterface $costCenters,
        protected VoucherRepositoryInterface $vouchers,
    ) {}

    //--------------------------------------------------
    /**
     * Every form that matches the filters, with the totals.
     *
     * @return array<string, mixed>
     */
    public function report(array $input): array
    {
        $years = $this->years();
        $filters = $this->filters($input, $years);
        $columns = $this->columns($filters);
        $allRows = $filters['year'] ? $this->rows($filters) : collect();
        $totalForms = $filters['status'] === self::STATUS_CANCELLED
            ? $allRows->count()
            : $allRows->where('status', '!=', self::STATUS_CANCELLED)->count();
        $rows = $this->sort($allRows->filter(fn (array $row) => $this->matches($row, $filters)), $filters, $columns)->values();

        return [
            'filters' => $filters,
            'years' => $years,
            'columns' => $columns,
            'groups' => $this->groups($columns),
            'rows' => $rows,
            'totals' => $this->totals($rows, $columns),
            'summary' => $this->summary($rows, $totalForms),
            'statuses' => self::statuses(),
        ];
    }

    //--------------------------------------------------
    /**
     * The same report, one page of its rows at a time.
     *
     * @return array<string, mixed>
     */
    public function page(array $input, int $page): array
    {
        $report = $this->report($input);
        $perPage = $report['filters']['per_page'];
        $page = min(max(1, $page), max(1, (int) ceil($report['rows']->count() / $perPage)));

        return [...$report, 'rows' => new LengthAwarePaginator(
            $report['rows']->forPage($page, $perPage)->values(),
            $report['rows']->count(),
            $perPage,
            $page
        )];
    }

    //--------------------------------------------------
    /** @return string[] newest first */
    public function years(): array
    {
        return $this->kept('years', fn () => $this->forms->years());
    }

    //--------------------------------------------------
    /**
     * Every form of a year, the cancelled ones too, with its "receipts": date, amount, reference.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function formsWithReceipts(string $year): Collection
    {
        $receipts = [];
        foreach ($this->forms->receiptsOfYear($year) as $receipt) {
            foreach (StudentFeeDocument::amountsPaid($receipt->description, $receipt->narration, (float) $receipt->credit) as $form => $amount) {
                $receipts[$form][] = ['date' => $receipt->entry_date, 'amount' => round($amount, 3), 'reference' => $receipt->reference];
            }
        }

        return $this->rows($this->filters(['year' => $year], [$year]))
            ->map(fn (array $form) => [...$form, 'receipts' => $receipts[$form['code']] ?? []]);
    }

    //--------------------------------------------------
    /**
     * Lists of the filters card.
     *
     * @return array<string, mixed>
     */
    public function options(): array
    {
        return [
            'branches' => $this->costCenters->all()->pluck('name', 'id'),
            'stages' => $this->forms->stages(),
        ];
    }

    //--------------------------------------------------
    /**
     * Number of forms and amounts of each branch.
     *
     * @return array<int, array<string, mixed>>
     */
    public function byBranch(Collection $rows): array
    {
        return $rows
            ->groupBy('branch')
            ->map(fn (Collection $own, string $branch) => ['branch' => $branch, 'forms' => $own->count(), ...$this->amounts($own)])
            ->sortBy('branch')
            ->values()
            ->all();
    }

    //--------------------------------------------------
    /** @return array<string, string> */
    public static function statuses(): array
    {
        return [
            self::STATUS_FULL => __('Fully paid'),
            self::STATUS_PARTIAL => __('Partly paid'),
            self::STATUS_NONE => __('Nothing paid'),
            self::STATUS_EXEMPT => __('Exempt (nothing due)'),
            self::STATUS_NOT_POSTED => __('Fees not posted yet'),
            self::STATUS_CANCELLED => __('Cancelled'),
        ];
    }

    //--------------------------------------------------
    protected function filters(array $input, array $years): array
    {
        $date = fn (string $key) => ! empty($input[$key]) ? Carbon::parse($input[$key])->toDateString() : null;
        $id = fn (string $key) => ! empty($input[$key]) ? (int) $input[$key] : null;
        $oneOf = fn (string $key, array $values) => in_array($input[$key] ?? null, $values, true) ? $input[$key] : null;

        $perPage = (int) ($input['per_page'] ?? self::PER_PAGE);

        return [
            'year' => $oneOf('year', $years) ?? $this->currentYear($years),
            'cost_center_id' => $id('cost_center_id'),
            'stage' => trim((string) ($input['stage'] ?? '')) ?: null,
            'fee_type' => $oneOf('fee_type', ['registration', 'tuition']),
            'status' => $oneOf('status', ['paid', ...array_keys(self::statuses())]),
            'from_date' => $date('from_date'),
            'to_date' => $date('to_date'),
            'show_student' => ! empty($input['show_student']),
            'show_parents' => ! empty($input['show_parents']),
            'search' => trim((string) ($input['search'] ?? '')),
            'sort' => (string) ($input['sort'] ?? ''),
            'direction' => $oneOf('direction', ['desc']) ?? 'asc',
            'per_page' => in_array($perPage, [10, 25, 50, 100, 200], true) ? $perPage : self::PER_PAGE,
        ];
    }

    //--------------------------------------------------
    /**
     * The year that has started, else the newest one.
     */
    public function currentYear(array $years): ?string
    {
        return collect($years)->first(fn (string $year) => $this->hasStarted($year)) ?? $years[0] ?? null;
    }

    //--------------------------------------------------
    protected function hasStarted(string $year): bool
    {
        return $this->yearStart($year)->lte(today());
    }

    //--------------------------------------------------
    /** An academic year starts on the first of September. */
    protected function yearStart(string $year): Carbon
    {
        return Carbon::create((int) substr($year, 0, 4), 9, 1);
    }

    //--------------------------------------------------
    /** @return Collection<int, array<string, mixed>> */
    protected function rows(array $filters): Collection
    {
        $year = $filters['year'];
        [$forms, $paid] = $this->kept($year, fn () => [
            $this->forms->formsOfYear($year)->map(fn ($form) => (array) $form)->all(),
            $this->paidByForm($year),
        ]);
        $forms = collect($forms)->map(fn (array $form) => (object) $form);
        $studentIds = $this->vouchers->studentIds($forms->pluck('student_code')->unique()->values()->all());
        $students = $this->forms->students(array_values(array_unique($studentIds)));
        $branches = $this->costCenters->all()->pluck('name', 'id');
        $hasStarted = $this->hasStarted($filters['year']);
        $yearStart = $this->yearStart($filters['year']);

        return $forms->map(function ($form) use ($filters, $paid, $studentIds, $students, $branches, $hasStarted, $yearStart) {
            $student = $students->get($studentIds[$form->student_code] ?? 0);
            // The birth date is a text, and may be anything
            $birth = preg_match('/^\d{4}-\d{2}-\d{2}/', (string) $student?->birth_date, $date) ? Carbon::parse($date[0]) : null;

            return [
                'code' => $form->code,
                'student' => $form->student_name ?? $student?->name_ar ?? $form->student_code,
                'student_id' => $student?->id,
                'student_code' => $form->student_code,
                'branch_id' => $form->cost_center_id,
                'branch' => $branches->get($form->cost_center_id, '—'),
                'stage' => $form->stage,
                'form_date' => $form->form_date,
                'start_date' => $form->start_date,
                'name_ar' => $student?->name_ar ?? $form->student_name,
                'name_en' => $student?->name_en ?? $form->student_name_en,
                'civil_id' => $student?->civil_id,
                'birth_date' => $birth?->toDateString(),
                'age_today' => $this->age($birth, today()),
                'age_at_start' => $this->age($birth, $yearStart),
                'class' => $student?->class,
                'guardian' => $form->guardian_name ?? $student?->guardian,
                'father_civil_id' => $student?->father_civil_id,
                'father_phone' => $student?->father_mobile,
                'mother_civil_id' => $student?->mother_civil_id,
                'mother_phone' => $student?->mother_mobile,
                ...$this->feeAmounts($form, $paid[$form->code] ?? 0.0, $filters['fee_type'], $hasStarted),
            ];
        });
    }

    //--------------------------------------------------
    /**
     * Fees, discount, paid and remaining of a form. What was paid settles the registration fee first.
     */
    protected function feeAmounts(object $form, float $paid, ?string $feeType, bool $hasStarted): array
    {
        $isPosted = $form->has_fees > 0;
        // The forms file names the withdrawals. A form whose year started without its fees was dropped before it.
        $isCancelled = $form->is_withdrawal || $form->reversed > 0 || (! $isPosted && $hasStarted);

        // Moved from an earlier form of the student, so it is a payment and not less income
        $form->registration_gross += $form->registration_moved;
        $form->tuition_gross += $form->tuition_moved;
        $paid += $form->registration_moved + $form->tuition_moved + $form->settled;

        $registrationNet = $form->registration_gross - $form->registration_discount;
        $tuitionNet = $form->tuition_gross - $form->tuition_discount;
        // Before its fees are posted, a form only has the advances that were paid
        $registrationPaid = min($paid, max(0.0, $isPosted ? $registrationNet : (float) $form->registration_advance));

        $fees = [
            'registration' => [$form->registration_gross, $form->registration_discount, $registrationNet, $registrationPaid],
            'tuition' => [$form->tuition_gross, $form->tuition_discount, $tuitionNet, $paid - $registrationPaid],
        ];

        $row = [];
        foreach ($fees as $fee => [$gross, $discount, $net, $feePaid]) {
            $row["{$fee}_gross"] = round($gross, 3);
            $row["{$fee}_discount_rate"] = $gross > 0 ? round($discount / $gross * 100, 2) : 0.0;
            $row["{$fee}_discount"] = round($discount, 3);
            $row["{$fee}_net"] = round($net, 3);
            $row["{$fee}_paid"] = round($feePaid, 3);
            $row["{$fee}_remaining"] = $isPosted ? round($net - $feePaid, 3) : 0.0;
        }

        foreach (['net', 'paid', 'remaining'] as $amount) {
            $row["total_{$amount}"] = round($row["registration_{$amount}"] + $row["tuition_{$amount}"], 3);
        }

        $shown = $feeType ?? 'total';
        foreach (['net', 'paid', 'remaining'] as $amount) {
            $row["shown_{$amount}"] = $row["{$shown}_{$amount}"];
        }

        $row['status'] = match (true) {
            $isCancelled => self::STATUS_CANCELLED,
            ! $isPosted => self::STATUS_NOT_POSTED,
            $row['shown_net'] < self::ROUNDING => self::STATUS_EXEMPT,
            $row['shown_paid'] < self::ROUNDING => self::STATUS_NONE,
            $row['shown_paid'] + 0.001 >= $row['shown_net'] => self::STATUS_FULL,
            default => self::STATUS_PARTIAL,
        };

        return $row;
    }

    //--------------------------------------------------
    /** What is read from the books, kept in files: a year is too big for the database cache. */
    protected function kept(string $what, \Closure $read): mixed
    {
        $this->version ??= $this->forms->version();
        $key = "registration-form-report:{$what}:{$this->version}";

        try {
            return Cache::store('file')->remember($key, self::KEPT_FOR, $read);
        } catch (\Throwable $e) {
            report($e);

            return $read();
        }
    }

    //--------------------------------------------------
    /** @return array<string, float> form code => money received for it */
    protected function paidByForm(string $year): array
    {
        $paid = [];

        foreach ($this->forms->receiptsOfYear($year) as $receipt) {
            foreach (StudentFeeDocument::amountsPaid($receipt->description, $receipt->narration, (float) $receipt->credit) as $document => $amount) {
                $paid[$document] = ($paid[$document] ?? 0.0) + $amount;
            }
        }

        return $paid;
    }

    //--------------------------------------------------
    protected function age(?Carbon $birth, Carbon $on): ?string
    {
        if (! $birth || $birth->gt($on)) {
            return null;
        }

        $age = $birth->diff($on);

        return __(':years y, :months m, :days d', ['years' => $age->y, 'months' => $age->m, 'days' => $age->d]);
    }

    //--------------------------------------------------
    protected function matches(array $row, array $filters): bool
    {
        // Cancelled forms are left out, unless they are what is asked for
        $statusMatches = match ($filters['status']) {
            null => $row['status'] !== self::STATUS_CANCELLED,
            'paid' => in_array($row['status'], [self::STATUS_FULL, self::STATUS_PARTIAL], true),
            default => $row['status'] === $filters['status'],
        };

        return $statusMatches
            && (! $filters['cost_center_id'] || (int) $row['branch_id'] === $filters['cost_center_id'])
            && (! $filters['stage'] || $row['stage'] === $filters['stage'])
            && (! $filters['from_date'] || $row['form_date'] >= $filters['from_date'])
            && (! $filters['to_date'] || $row['form_date'] <= $filters['to_date'])
            && $this->matchesSearch($row, $filters['search']);
    }

    //--------------------------------------------------
    protected function matchesSearch(array $row, string $search): bool
    {
        if ($search === '') {
            return true;
        }

        $text = self::normalize(implode(' ', array_intersect_key($row, array_flip([
            'code', 'student', 'name_ar', 'name_en', 'civil_id',
            'guardian', 'father_civil_id', 'father_phone', 'mother_civil_id', 'mother_phone',
        ]))));

        foreach (explode(' ', self::normalize($search)) as $word) {
            if (! str_contains($text, $word)) {
                return false;
            }
        }

        return true;
    }

    //--------------------------------------------------
    /** Same letters whatever the way they are written, as in report-search.js. */
    public static function normalize(string $text): string
    {
        $text = preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', mb_strtolower($text));
        $text = strtr($text, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه', 'ى' => 'ي',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);

        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    //--------------------------------------------------
    protected function sort(Collection $rows, array $filters, array $columns): Collection
    {
        $key = isset($columns[$filters['sort']]) ? $filters['sort'] : null;

        if (! $key) {
            return $rows->sortByDesc(fn (array $row) => [$row['form_date'], $row['code']]);
        }

        // Ages sort by the birth date: the older, the bigger
        $isAge = in_array($key, ['age_today', 'age_at_start'], true);
        $descending = ($filters['direction'] === 'desc') !== $isAge;
        [$empty, $filled] = $rows->partition(fn (array $row) => $row[$key] === null || $row[$key] === '');

        return $filled->sortBy($isAge ? 'birth_date' : $key, SORT_REGULAR, $descending)->concat($empty);
    }

    //--------------------------------------------------
    /**
     * Columns of the page, the printed copy and the export: key => [label, type, group].
     * Types: text, ltr, date, money, percent, status.
     *
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    protected function columns(array $filters): array
    {
        $columns = [
            'code' => [__('Form code'), 'ltr', ''],
            'student' => [__('Student'), 'text', ''],
            'branch' => [__('Branch'), 'text', ''],
            'stage' => [__('Stage'), 'text', ''],
            'form_date' => [__('Registration date'), 'date', ''],
            'start_date' => [__('Fees posting date'), 'date', ''],
        ];

        if ($filters['show_student']) {
            $group = __('Student details');
            $columns += [
                'name_ar' => [__('Name in Arabic'), 'text', $group],
                'name_en' => [__('Name in English'), 'ltr', $group],
                'civil_id' => [__('Civil ID'), 'ltr', $group],
                'birth_date' => [__('Birth date'), 'date', $group],
                'age_today' => [__('Age today'), 'text', $group],
                'age_at_start' => [__('Age at the start of the year'), 'text', $group],
                'class' => [__('Current class'), 'text', $group],
            ];
        }

        if ($filters['show_parents']) {
            $columns['guardian'] = [__('Guardian'), 'text', ''];
            foreach (['father' => __('Father'), 'mother' => __('Mother')] as $parent => $group) {
                $columns += [
                    "{$parent}_civil_id" => [__('Civil ID'), 'ltr', $group],
                    "{$parent}_phone" => [__('Phone'), 'ltr', $group],
                ];
            }
        }

        foreach (['registration' => __('Registration fees'), 'tuition' => __('Tuition fees')] as $fee => $group) {
            if (! $filters['fee_type'] || $filters['fee_type'] === $fee) {
                $columns += [
                    "{$fee}_gross" => [__('Before discount'), 'money', $group],
                    "{$fee}_discount_rate" => [__('Discount %'), 'percent', $group],
                    "{$fee}_discount" => [__('Discount amount'), 'money', $group],
                    "{$fee}_net" => [__('After discount'), 'money', $group],
                    "{$fee}_paid" => [__('Amount paid'), 'money', $group],
                    "{$fee}_remaining" => [__('Remaining'), 'money', $group],
                ];
            }
        }

        if (! $filters['fee_type']) {
            $group = __('Total');
            $columns += [
                'total_net' => [__('Amount due'), 'money', $group],
                'total_paid' => [__('Amount paid'), 'money', $group],
                'total_remaining' => [__('Remaining'), 'money', $group],
            ];
        }

        return $columns + ['status' => [__('Status'), 'status', '']];
    }

    //--------------------------------------------------
    /**
     * Upper row of the titles: the group of each run of columns, and the columns under it.
     *
     * @return array<int, array{label: string, columns: string[]}>
     */
    protected function groups(array $columns): array
    {
        $groups = [];

        foreach ($columns as $key => [, , $group]) {
            $last = array_key_last($groups);

            if ($group !== '' && $last !== null && $groups[$last]['label'] === $group) {
                $groups[$last]['columns'][] = $key;
            } else {
                $groups[] = ['label' => $group, 'columns' => [$key]];
            }
        }

        return $groups;
    }

    //--------------------------------------------------
    /** Text of a value on the page and the printed copy. */
    public static function display(mixed $value, string $type): string
    {
        return match (true) {
            $value === null || $value === '' => '—',
            $type === 'money' => number_format($value, 3),
            $type === 'percent' => rtrim(rtrim(number_format($value, 2), '0'), '.') . '%',
            $type === 'status' => self::statuses()[$value],
            default => (string) $value,
        };
    }

    //--------------------------------------------------
    /** @return array<string, float> */
    public function totals(Collection $rows, array $columns): array
    {
        $totals = [];

        foreach ($columns as $key => [, $type]) {
            if ($type === 'money') {
                $totals[$key] = round($rows->sum($key), 3);
            }
        }

        foreach (['registration', 'tuition'] as $fee) {
            if (isset($columns["{$fee}_discount_rate"])) {
                $gross = $totals["{$fee}_gross"];
                $totals["{$fee}_discount_rate"] = $gross > 0 ? round($totals["{$fee}_discount"] / $gross * 100, 2) : 0.0;
            }
        }

        return $totals;
    }

    //--------------------------------------------------
    /** @return array<string, mixed> */
    protected function summary(Collection $rows, int $totalForms = 0): array
    {
        $counts = $rows->countBy('status');
        $discount = round($rows->sum(fn (array $row) => ($row['registration_discount'] ?? 0) + ($row['tuition_discount'] ?? 0)), 3);

        return [
            'forms' => $rows->count(),
            'total_forms' => max($totalForms, $rows->count()),
            ...$this->amounts($rows),
            'discount' => $discount,
            'statuses' => array_map(fn (string $status) => $counts->get($status, 0), array_combine(array_keys(self::statuses()), array_keys(self::statuses()))),
        ];
    }

    //--------------------------------------------------
    /** @return array{net: float, paid: float, remaining: float} */
    protected function amounts(Collection $rows): array
    {
        return [
            'net' => round($rows->sum('shown_net'), 3),
            'paid' => round($rows->sum('shown_paid'), 3),
            'remaining' => round($rows->sum('shown_remaining'), 3),
        ];
    }
}
