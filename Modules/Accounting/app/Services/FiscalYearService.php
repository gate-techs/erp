<?php

namespace Modules\Accounting\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Models\FiscalYear;
use Modules\Accounting\Repositories\Contracts\FiscalYearRepositoryInterface;
use Modules\Accounting\Services\FinancialActionNotifier;

class FiscalYearService
{
    /** What the year filter sends to see every year, the closed ones included. */
    public const ALL_YEARS = 'all';

    //===============================
    public function __construct(
        protected FiscalYearRepositoryInterface $repository
    ) {}

    //===============================
    public function getFiscalYears(array $filters = []): Collection
    {
        return $this->repository->getAll($filters);
    }

    //===============================
    public function getDataTableQuery(array $filters = []): \Illuminate\Database\Eloquent\Builder
    {
        return $this->repository->getDataTableQuery($filters);
    }

    //===============================
    public function getFiscalYear(int $id): ?FiscalYear
    {
        return $this->repository->findById($id);
    }

    //===============================
    /**
     * The year to work in, among the years of one entity: the open one that holds today, or the open one that starts last.
     */
    public static function currentAmong(Collection $years): ?FiscalYear
    {
        $open = $years->where('status', 'open')->sortByDesc('start_date');

        return $open->first(fn (FiscalYear $year) => today()->between($year->start_date, $year->end_date)) ?? $open->first();
    }

    //===============================
    /**
     * Open year of the entity. Without an entity: that of the first entity that has one.
     */
    public function openYear(?int $entityId = null): ?FiscalYear
    {
        $years = $this->repository->openYears($entityId);

        return self::currentAmong($years->where('entity_id', $years->first()?->entity_id));
    }

    //===============================
    /**
     * First day of the fiscal year a date falls in.
     * Over all the entities it is the latest of their starts, so no closed year comes in.
     */
    public function yearStart(string $date, ?int $entityId = null): string
    {
        return $this->repository->yearOfDate($date, $entityId)?->start_date->toDateString()
            ?? Carbon::parse($date)->startOfYear()->toDateString();
    }

    //===============================
    /**
     * Filters a screen lacks to show one period. Dates that are given always win.
     *
     * - no year and no dates: the open year. When the entity is not mentioned at all, the entity of that year too
     * - a year: its dates
     * - ALL_YEARS: from the first year on
     *
     * The period stops at today, unless $wholeYear.
     *
     * @param array<string, mixed> $input
     * @return array<string, int|string>
     */
    public function periodFor(array $input, bool $wholeYear = false): array
    {
        $entityId = (int) ($input['entity_id'] ?? 0) ?: null;
        $to = $input['to_date'] ?? $input['as_of'] ?? null;

        if (! empty($to) || ! empty($input['from_date'])) {
            $isDate = is_string($to) && strtotime($to) !== false;

            return $isDate && empty($input['from_date']) ? ['from_date' => $this->yearStart($to, $entityId)] : [];
        }

        if (($input['fiscal_year_id'] ?? null) === self::ALL_YEARS) {
            $start = $this->repository->firstStartDate($entityId);

            return $start ? $this->period($start, $this->repository->lastEndDate($entityId), $wholeYear) : [];
        }

        if ($yearId = (int) ($input['fiscal_year_id'] ?? 0)) {
            $year = $this->repository->findById($yearId, []);

            return $year ? $this->period($year->start_date, $year->end_date, $wholeYear) : [];
        }

        // "All entities" was chosen: their years differ, so there is no one year to select
        if (! $entityId && array_key_exists('entity_id', $input)) {
            $today = today()->toDateString();

            return $this->period($this->yearStart($today), $today, $wholeYear);
        }

        $year = $this->openYear($entityId);

        return $year
            ? ['entity_id' => $year->entity_id, 'fiscal_year_id' => $year->id, ...$this->period($year->start_date, $year->end_date, $wholeYear)]
            : [];
    }

    //===============================
    /**
     * @return array{from_date: string, to_date: string, as_of: string}
     */
    protected function period(string|Carbon $start, string|Carbon $end, bool $wholeYear): array
    {
        [$start, $end] = [Carbon::parse($start), Carbon::parse($end)];

        if (! $wholeYear && $end->isFuture() && ! $start->isFuture()) {
            $end = today();
        }

        return ['from_date' => $start->toDateString(), 'to_date' => $end->toDateString(), 'as_of' => $end->toDateString()];
    }

    //===============================
    public function createFiscalYear(array $data, ?int $userId = null): FiscalYear
    {
        $this->validateDatesAndOverlap($data);

        return DB::transaction(function () use ($data, $userId) {
            $data['created_by'] = $userId;
            $data['status'] = 'open';

            return $this->repository->create($this->prepareData($data));
        });
    }

    //===============================
    public function updateFiscalYear(int|FiscalYear $fiscalYear, array $data): FiscalYear
    {
        $model = $fiscalYear instanceof FiscalYear ? $fiscalYear : $this->repository->findById($fiscalYear);

        if (!$model) {
            throw ValidationException::withMessages(['fiscal_year' => __('Fiscal year not found.')]);
        }

        $this->validateDatesAndOverlap($data, $model->id);

        return $this->repository->update($model, $this->prepareData($data));
    }

    //===============================
    public function deleteFiscalYear(int|FiscalYear $fiscalYear): bool
    {
        $model = $fiscalYear instanceof FiscalYear ? $fiscalYear : $this->repository->findById($fiscalYear);

        if (!$model) {
            return false;
        }

        if ($model->status !== 'open') {
            throw ValidationException::withMessages(['fiscal_year' => __('Only open fiscal years can be deleted.')]);
        }

        return $this->repository->delete($model);
    }

    //===============================
    public function changeStatus(int|FiscalYear $fiscalYear, ?int $userId = null): FiscalYear
    {
        $model = $fiscalYear instanceof FiscalYear ? $fiscalYear : $this->repository->findById($fiscalYear);

        if (!$model) {
            throw ValidationException::withMessages(['fiscal_year' => __('Fiscal year not found.')]);
        }

        $isClosing = $model->status === 'open';

        $updated = $this->repository->update($model, [
            'status' => $isClosing ? 'closed' : 'open',
            'closed_by' => $isClosing ? $userId : null,
            'closed_at' => $isClosing ? now() : null,
        ]);

        app(FinancialActionNotifier::class)->notify(
            $isClosing ? __('إغلاق سنة مالية') : __('إعادة فتح سنة مالية'),
            [
                'module' => 'accounting',
                'entity_id' => $model->entity_id,
                'entry_number' => $model->start_date?->format('Y-m-d') . ' -> ' . $model->end_date?->format('Y-m-d'),
                'entity_name' => $model->entity?->translate(app()->getLocale())?->name ?? $model->entity?->code,
                'action_date' => now()->format('Y-m-d'),
                'performed_by' => auth()->user()?->name ?? __('System'),
                'url' => route('accounting.fiscal-years.index'),
            ]
        );

        return $updated;
    }

    //===============================
    protected function validateDatesAndOverlap(array $data, ?int $ignoreId = null): void
    {
        $startDate = Carbon::parse($data['start_date']);
        $endDate = Carbon::parse($data['end_date']);

        if ($startDate->greaterThan($endDate)) {
            throw ValidationException::withMessages([
                'end_date' => __('The end date must be after or equal to the start date.'),
            ]);
        }

        if ($this->repository->hasOverlap((int) $data['entity_id'], $startDate->toDateString(), $endDate->toDateString(), $ignoreId)) {
            throw ValidationException::withMessages([
                'start_date' => __('This fiscal year overlaps another fiscal year for the selected entity.'),
            ]);
        }
    }

    //===============================
    protected function prepareData(array $input): array
    {
        $data = $input;

        $nameAr = trim((string) ($input['name_ar'] ?? ''));
        $nameEn = trim((string) ($input['name_en'] ?? '')) ?: $nameAr;

        $data['ar'] = [
            'name' => $nameAr,
            'description' => $input['description_ar'] ?? null,
        ];
        $data['en'] = [
            'name' => $nameEn,
            'description' => $input['description_en'] ?? null,
        ];

        foreach (['name_ar', 'name_en', 'description_ar', 'description_en'] as $field) {
            unset($data[$field]);
        }

        return $data;
    }
}
