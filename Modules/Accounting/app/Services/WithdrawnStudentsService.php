<?php

namespace Modules\Accounting\Services;

use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Repositories\Contracts\VoucherRepositoryInterface;
use Modules\Accounting\Repositories\Contracts\WithdrawnStudentsRepositoryInterface;
use Modules\Accounting\Support\StudentFeeDocument;
use Modules\Nursery\Models\StudentWithdrawalRequest;

/**
 * Withdrawal requests as finance sees them: what the student owes in the books, and the approval. The withdrawals
 * of the old system are here too, from the registration forms file when they have no request.
 * Approving makes no entry; refunds and the remaining fees are the accountant's to post.
 */
class WithdrawnStudentsService
{
    public const ALL_YEARS = 'all';

    private const PER_PAGE = 50;

    /** Texts sent to the review window with each row. */
    private const DETAILS = ['reason', 'guardian', 'parental_financial_obligations', 'management_report', 'finance_note', 'rejection_reason'];

    //--------------------------------------------------
    public function __construct(
        protected WithdrawnStudentsRepositoryInterface $repository,
        protected VoucherRepositoryInterface $vouchers,
    ) {}

    //--------------------------------------------------
    /**
     * Every request that matches the filters, with the totals.
     *
     * @return array<string, mixed>
     */
    public function report(array $input): array
    {
        $all = $this->requests();
        $years = $all->pluck('year')->push($this->yearOf(today()->toDateString()))->unique()->sortDesc()->values()->all();
        $filters = $this->filters($input, $years);
        $columns = $this->columns();
        $rows = $this->withAmounts($all->filter(fn ($request) => $this->matches($request, $filters))->values());
        $rows = $this->sort($rows, $filters, $columns)->values();
        $approved = $rows->where('status', StudentWithdrawalRequest::FINANCE_APPROVED);

        return [
            'filters' => $filters,
            'years' => $years,
            'columns' => $columns,
            'groups' => array_map(fn (string $key) => ['label' => '', 'columns' => [$key]], array_keys($columns)),
            'rows' => $rows,
            'totals' => $this->totals($rows, $columns),
            'summary' => [
                'requests' => $rows->count(),
                'students' => $approved->pluck('student_code')->unique()->count(),
                'pending' => $this->repository->pendingCount(),
            ],
            'statuses' => self::statuses(),
            'branches' => $all->pluck('branch', 'branch_key')->filter()->sort()->all(),
            'stages' => $all->pluck('stage', 'stage')->filter()->sort()->all(),
        ];
    }

    //--------------------------------------------------
    /** The same report, one page of its rows at a time. */
    public function page(array $input, int $page): array
    {
        $report = $this->report($input);
        $perPage = $report['filters']['per_page'];
        $page = min(max(1, $page), max(1, (int) ceil($report['rows']->count() / $perPage)));

        return [...$report, 'rows' => new LengthAwarePaginator(
            $report['rows']->forPage($page, $perPage)->values(), $report['rows']->count(), $perPage, $page
        )];
    }

    //--------------------------------------------------
    /** @return Collection<int, object> every withdrawal, with the code of its student and its school year, latest first */
    protected function requests(): Collection
    {
        $requests = $this->repository->requests();
        $forms = $this->repository->withdrawnForms(RegistrationPerformanceService::MOVES);
        $codes = $this->vouchers->studentCodes($requests->pluck('student_id')->unique()->all());
        $studentIds = $this->vouchers->studentIds($forms->pluck('student_code')->all());
        $present = $this->repository->presentStudents(array_values($studentIds));
        $requested = $requests->whereNull('form_code')->pluck('student_id')->all();
        $empty = ['id' => null, 'student_id' => null, 'civil_id' => null, 'student_status' => null, 'reviewer' => null, 'reviewed_at' => null,
            ...array_fill_keys(self::DETAILS, null)];

        return $requests->concat($forms->reject(
            // Their own request is here instead
            fn ($form) => in_array($studentIds[$form->student_code] ?? null, $requested, true)
        ))->map(function ($request) use ($codes, $studentIds, $present, $empty) {
            $request = (object) ((array) $request + $empty);
            $request->student_id ??= $studentIds[$request->student_code] ?? null;
            $request->student_status ??= in_array($request->student_id, $present, true) ? 1 : null;
            $request->student_code ??= StudentFeeDocument::studentCode($request->form_code) ?? $codes[$request->student_id][0] ?? null;
            $request->year = StudentFeeDocument::schoolYear($request->form_code) ?? $this->yearOf($request->withdrawal_date ?? $request->request_date);
            $request->branch = preg_replace('/^فرع\s+/u', '', (string) $request->branch) ?: null;
            $request->branch_key = RegistrationFormsReportService::normalize((string) $request->branch);

            return $request;
        })->sortByDesc(fn ($request) => $request->withdrawal_date ?? $request->request_date)->values();
    }

    //--------------------------------------------------
    public function approve(int $id, string $withdrawalDate, ?string $note, int $userId): void
    {
        $this->repository->transaction(function () use ($id, $withdrawalDate, $note, $userId) {
            $request = $this->openRequest($id);
            $this->repository->save($request, [
                'finance_status' => StudentWithdrawalRequest::FINANCE_APPROVED,
                'withdrawal_date' => $withdrawalDate,
                'finance_note' => $note,
                'rejection_reason' => null,
                'reviewed_by' => $userId,
                'reviewed_at' => now(),
            ]);

            if ($withdrawalDate <= today()->toDateString()) {
                $this->apply($request);
            }
        });
    }

    //--------------------------------------------------
    public function reject(int $id, string $reason, int $userId): void
    {
        $this->repository->transaction(fn () => $this->repository->save($this->openRequest($id), [
            'finance_status' => StudentWithdrawalRequest::FINANCE_REJECTED,
            'rejection_reason' => $reason,
            'reviewed_by' => $userId,
            'reviewed_at' => now(),
        ]));
    }

    //--------------------------------------------------
    /** Requests approved for a later day, once that day comes. */
    public function applyDue(): int
    {
        return $this->repository->transaction(
            fn () => $this->repository->dueRequests(today()->toDateString())->each(fn ($request) => $this->apply($request))->count()
        );
    }

    //--------------------------------------------------
    protected function apply(StudentWithdrawalRequest $request): void
    {
        $this->repository->withdrawStudent($request->student_id);
        $this->repository->save($request, ['applied_at' => now()]);
    }

    //--------------------------------------------------
    protected function openRequest(int $id): StudentWithdrawalRequest
    {
        $request = $this->repository->findForReview($id);

        if ($request->finance_status !== StudentWithdrawalRequest::FINANCE_PENDING) {
            throw ValidationException::withMessages(['request' => __('This request was already reviewed.')]);
        }

        return $request;
    }

    //--------------------------------------------------
    /** @return array<string, string> */
    public static function statuses(): array
    {
        return [
            StudentWithdrawalRequest::FINANCE_PENDING => __('Waiting for approval'),
            StudentWithdrawalRequest::FINANCE_APPROVED => __('Approved'),
            StudentWithdrawalRequest::FINANCE_REJECTED => __('Rejected'),
        ];
    }

    //--------------------------------------------------
    protected function filters(array $input, array $years): array
    {
        $oneOf = fn (string $key, array $values) => in_array($input[$key] ?? null, $values, true) ? $input[$key] : null;
        $date = fn (string $key) => ! empty($input[$key]) ? Carbon::parse($input[$key])->toDateString() : null;
        $perPage = (int) ($input['per_page'] ?? self::PER_PAGE);

        return [
            'year' => $oneOf('year', [self::ALL_YEARS, ...$years]) ?? $this->yearOf(today()->toDateString()),
            'branch' => trim((string) ($input['branch'] ?? '')) ?: null,
            'stage' => trim((string) ($input['stage'] ?? '')) ?: null,
            'status' => $oneOf('status', array_keys(self::statuses())),
            'from_date' => $date('from_date'),
            'to_date' => $date('to_date'),
            'search' => trim((string) ($input['search'] ?? '')),
            'sort' => (string) ($input['sort'] ?? ''),
            'direction' => $oneOf('direction', ['desc']) ?? 'asc',
            'per_page' => in_array($perPage, [10, 25, 50, 100, 200], true) ? $perPage : self::PER_PAGE,
        ];
    }

    //--------------------------------------------------
    /** An academic year starts on the first of September. */
    protected function yearOf(string $date): string
    {
        $day = Carbon::parse($date);
        $start = $day->month >= 9 ? $day->year : $day->year - 1;

        return $start . '-' . ($start + 1);
    }

    //--------------------------------------------------
    protected function matches(object $request, array $filters): bool
    {
        $day = $request->withdrawal_date ?? $request->request_date;

        return ($filters['year'] === self::ALL_YEARS || $request->year === $filters['year'])
            && (! $filters['branch'] || $request->branch_key === $filters['branch'])
            && (! $filters['stage'] || $request->stage === $filters['stage'])
            && (! $filters['status'] || $request->status === $filters['status'])
            && (! $filters['from_date'] || $day >= $filters['from_date'])
            && (! $filters['to_date'] || $day <= $filters['to_date'])
            && $this->matchesSearch($request, $filters['search']);
    }

    //--------------------------------------------------
    protected function matchesSearch(object $request, string $search): bool
    {
        $normalize = RegistrationFormsReportService::normalize(...);
        $text = $normalize(implode(' ', [$request->student, $request->student_code, $request->civil_id, $request->form_code, $request->guardian]));

        return collect(explode(' ', $normalize($search)))->every(fn (string $word) => $word === '' || str_contains($text, $word));
    }

    //--------------------------------------------------
    /** @return Collection<int, array<string, mixed>> */
    protected function withAmounts(Collection $requests): Collection
    {
        [$balances, $due, $paid, $formOf] = $this->amounts($requests);
        $statuses = self::statuses();

        return $requests->map(function ($request) use ($balances, $due, $paid, $formOf, $statuses) {
            $form = $request->form_code ?? $formOf[$request->student_code][$request->year] ?? '';
            $owed = round($due[$form] ?? 0.0, 3);
            $received = round($paid[$form] ?? 0.0, 3);

            return [
                'id' => $request->id,
                'student_id' => $request->student_id,
                'student_code' => $request->student_code,
                'student' => $request->student ?: '—',
                'civil_id' => $request->civil_id,
                'branch' => $request->branch,
                'stage' => $request->stage,
                'year' => $request->year,
                'request_date' => substr($request->request_date, 0, 10),
                'withdrawal_date' => $request->withdrawal_date ? substr($request->withdrawal_date, 0, 10) : null,
                'net' => $owed + 0.0,
                'paid' => $received,
                'remaining' => round($owed - $received, 3) + 0.0,
                'balance' => round($balances[$request->student_code] ?? 0.0, 3) + 0.0,
                'status' => $request->status,
                'status_name' => $statuses[$request->status] ?? $request->status,
                'student_status' => match (true) {
                    ! $request->student_id => __('Not in the system'),
                    (int) $request->student_status === 1 => __('Still enrolled'),
                    default => __('Withdrawn'),
                },
                'is_open' => $request->status === StudentWithdrawalRequest::FINANCE_PENDING,
                'reviewed_by' => $request->form_code ? __('Old system') : $request->reviewer,
                'reviewed_at' => $request->reviewed_at ? substr($request->reviewed_at, 0, 16) : null,
                ...collect(self::DETAILS)->mapWithKeys(fn (string $key) => [$key => $request->{$key}])->all(),
            ];
        });
    }

    //--------------------------------------------------
    /**
     * From the entries on the students' receivable: the balance of each student, and for each form
     * what is due (advances and fees, less what the withdrawal cancelled) and what was received.
     *
     * @return array{0: array<string, float>, 1: array<string, float>, 2: array<string, float>, 3: array<string, array<string, string>>}
     */
    protected function amounts(Collection $requests): array
    {
        $balances = $due = $paid = $formOf = [];

        foreach ($this->repository->movements($requests->pluck('student_code')->filter()->unique()->values()->all()) as $line) {
            $reference = (string) $line->reference;
            $balances[$line->code] = ($balances[$line->code] ?? 0.0) + $line->debit - $line->credit;

            if (! $line->is_receipt && $year = StudentFeeDocument::schoolYear($reference)) {
                $due[$reference] = ($due[$reference] ?? 0.0) + $line->debit - $line->credit;
                $formOf[$line->code][$year] = $reference;
            } else {
                foreach (StudentFeeDocument::netPaid($line) as $document => $amount) {
                    $paid[$document] = ($paid[$document] ?? 0.0) + $amount;
                }
            }
        }

        return [$balances, $due, $paid, $formOf];
    }

    //--------------------------------------------------
    /**
     * Columns of the page, the printed copy and the export: key => [label, type, group].
     *
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    protected function columns(): array
    {
        return [
            'student' => [__('Student'), 'text', ''],
            'student_code' => [__('Student code'), 'ltr', ''],
            'branch' => [__('Branch'), 'text', ''],
            'stage' => [__('Stage'), 'text', ''],
            'year' => [__('Academic year'), 'ltr', ''],
            'request_date' => [__('Request date'), 'date', ''],
            'withdrawal_date' => [__('Withdrawal date'), 'date', ''],
            'net' => [__('Due after the withdrawal'), 'money', ''],
            'paid' => [__('Amount paid'), 'money', ''],
            'remaining' => [__('Remaining'), 'money', ''],
            'balance' => [__('Student balance in the books'), 'money', ''],
            'status_name' => [__('Request status'), 'text', ''],
            'student_status' => [__('Student status'), 'text', ''],
            'reviewed_by' => [__('Reviewed by'), 'text', ''],
        ];
    }

    //--------------------------------------------------
    protected function sort(Collection $rows, array $filters, array $columns): Collection
    {
        if (! isset($columns[$filters['sort']])) {
            // What waits for a decision comes first, then the latest withdrawal
            return $rows->sortByDesc(fn (array $row) => $row['is_open'] ? 1 : 0);
        }

        return $rows->sortBy($filters['sort'], SORT_REGULAR, $filters['direction'] === 'desc');
    }

    //--------------------------------------------------
    /** A student with two requests has one balance. */
    protected function totals(Collection $rows, array $columns): array
    {
        $totals = [];
        foreach ($columns as $key => [, $type]) {
            if ($type === 'money') {
                $totals[$key] = round(($key === 'balance' ? $rows->unique('student_code') : $rows)->sum($key), 3);
            }
        }

        return $totals;
    }
}
