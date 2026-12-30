<?php

namespace Modules\Accounting\Services;

use Illuminate\Support\Collection;
use Modules\Accounting\Repositories\Contracts\CostCenterRepositoryInterface;
use Modules\Accounting\Repositories\Contracts\RegistrationPerformanceRepositoryInterface;

/**
 * Registration performance: registered students of each branch against its target, by stage and by
 * source, with the staff children and the withdrawals. A form that is not a withdrawal is active.
 */
class RegistrationPerformanceService
{
    public const STAGES = ['Toddlers', 'Pre-KG', 'KG1', 'KG2'];

    /** From these achievement rates a branch is green, then amber. */
    public const EXCELLENT = 95;
    public const MIDDLE = 75;

    /** Up to these withdrawal rates a branch is green, then amber. */
    public const WITHDRAWAL_LOW = 4;
    public const WITHDRAWAL_HIGH = 8;

    /** Staff children do not count towards the target. */
    private const STAFF = 'Staff';

    /** The student stays and only moved to another form, so this is not a withdrawal. */
    public const MOVES = ['Stage Change Withdrawal', 'Branch Convert Withdrawal', 'Reschedule Withdrawal', 'Discount Withdrawal'];

    private const EXHIBITIONS = ['Booth 360' => '360 exhibition', 'Promenade Booth' => 'Promenade exhibition'];

    /** Category in the forms => its name on the report. */
    private const SOURCES = [
        'Promenade Booth' => 'Promenade exhibition',
        'EQUATE' => 'EQUATE',
        'Booth 360' => '360 exhibition',
        'Re-Registration Promotional messages' => 'Re-registration by promotional messages',
        'Neighbours' => 'Neighbours',
        'Billboards' => 'Billboards',
        'Influencers' => 'Social media influencers',
        'Walk In' => 'Walk-in without prior knowledge',
        'TikTok' => 'TikTok',
        'Newspapers' => 'Newspaper ads',
        'Snapchat' => 'Snapchat',
        'Instagram' => 'Instagram',
        'Boubyan' => 'Boubyan',
        'Ruba' => 'Ruba',
        'Siblings' => 'Siblings (relatives)',
        self::STAFF => 'Staff team',
        'By Sponser' => 'Sponsors',
        'Re-Registration' => 'Re-registration',
    ];

    //--------------------------------------------------
    public function __construct(
        protected RegistrationPerformanceRepositoryInterface $repository,
        protected CostCenterRepositoryInterface $costCenters,
    ) {}

    //--------------------------------------------------
    /**
     * @param array{year?: ?string, branch?: ?string} $input  branch: the id of a branch, or "region-4"
     * @return array<string, mixed>
     */
    public function report(array $input): array
    {
        $years = $this->repository->years();
        $all = $this->branches();
        $filters = $this->filters($input, $years, $all);
        $chosen = $all
            ->when($filters['region'], fn (Collection $own) => $own->where('region', $filters['region']))
            ->when($filters['branch_id'], fn (Collection $own) => $own->where('id', $filters['branch_id']));

        $branches = $filters['year'] ? $this->figures($chosen, $filters['year']) : collect();

        return [
            'filters' => $filters,
            'years' => $years,
            'asOf' => $this->repository->lastFormDate(),
            'allBranches' => $all,
            'regionOptions' => $this->regionOptions($all),
            'branches' => $branches,
            'total' => $this->total($branches),
            'regions' => $filters['region'] || $filters['branch_id'] ? collect() : $this->regions($branches),
            'exhibitions' => $this->exhibitions($branches),
            'sources' => $this->sources($branches),
            'targets' => $filters['year'] ? $this->repository->targets($filters['year'], $all->pluck('id')->all()) : [],
        ];
    }

    //--------------------------------------------------
    /**
     * @param array<int, array{target?: mixed, region?: mixed}> $rows branch id => what was typed
     */
    public function saveTargets(string $year, array $rows): void
    {
        $rows = array_intersect_key($rows, array_flip($this->branches()->pluck('id')->all()));
        $number = fn (string $field) => array_map(fn (array $row) => (int) ($row[$field] ?? 0) ?: null, $rows);

        $this->repository->transaction(function () use ($year, $number) {
            $this->repository->saveTargets($year, $number('target'));
            $this->repository->saveRegions($number('region'));
        });
    }

    //--------------------------------------------------
    /**
     * Branches the user can choose from. To limit a branch manager to one branch, limit this list:
     * the filters, the figures and the saved targets all come from it.
     *
     * @return Collection<int, array{id: int, name: string, region: ?int}>
     */
    protected function branches(): Collection
    {
        return $this->costCenters->all()
            ->whereIn('id', $this->repository->branchIds())
            ->sortBy('id')
            ->map(fn ($branch) => [
                'id' => $branch->id,
                'name' => $branch->name,
                'region' => $branch->region,
            ])
            ->values();
    }

    //--------------------------------------------------
    protected function filters(array $input, array $years, Collection $branches): array
    {
        $chosen = (string) ($input['branch'] ?? '');
        $region = str_starts_with($chosen, 'region-') ? (int) substr($chosen, 7) : null;
        $branch = $branches->firstWhere('id', (int) $chosen);

        return [
            'year' => in_array($input['year'] ?? null, $years, true) ? $input['year'] : $this->currentYear($years),
            'region' => $region && $branches->contains('region', $region) ? $region : null,
            'branch_id' => $branch['id'] ?? null,
        ];
    }

    //--------------------------------------------------
    /** The year that has started (first of September), else the newest one. */
    protected function currentYear(array $years): ?string
    {
        return collect($years)->first(fn (string $year) => substr($year, 0, 4) . '-09-01' <= today()->toDateString()) ?? $years[0] ?? null;
    }

    //--------------------------------------------------
    /** Branches that had a form or a target that year. */
    protected function figures(Collection $branches, string $year): Collection
    {
        $ids = $branches->pluck('id')->all();
        $counts = $this->repository->counts($year, $ids)->groupBy('cost_center_id');
        $targets = $this->repository->targets($year, $ids);

        return $branches
            ->filter(fn (array $branch) => $counts->has($branch['id']) || isset($targets[$branch['id']]))
            ->map(function (array $branch) use ($counts, $targets) {
                [$withdrawn, $active] = $counts->get($branch['id'], collect())->partition(fn ($row) => (bool) $row->is_withdrawal);
                [$staff, $counted] = $active->partition(fn ($row) => $row->category === self::STAFF);

                return $this->withRates([
                    ...$branch,
                    'counted' => $this->byStage($counted),
                    'active' => $this->byStage($active),
                    'staff' => $this->byStage($staff),
                    'withdrawn' => $this->byStage($withdrawn->reject(fn ($row) => in_array($row->category, self::MOVES, true))),
                    'exhibitions' => array_map(
                        fn (string $category) => $this->byStage($active->where('category', $category)),
                        array_combine(array_keys(self::EXHIBITIONS), array_keys(self::EXHIBITIONS))
                    ),
                    'sources' => $active
                        ->groupBy(fn ($row) => isset(self::SOURCES[$row->category]) ? $row->category : '')
                        ->map(fn (Collection $own) => (int) $own->sum('forms'))
                        ->all(),
                    'target' => (int) ($targets[$branch['id']] ?? 0),
                ]);
            })
            ->values();
    }

    //--------------------------------------------------
    /** @return array<string, int> stage => students, and their total */
    protected function byStage(Collection $rows): array
    {
        $stages = [];
        foreach (self::STAGES as $stage) {
            $stages[$stage] = (int) $rows->where('stage', $stage)->sum('forms');
        }

        return [...$stages, 'total' => (int) $rows->sum('forms')];
    }

    //--------------------------------------------------
    /** Rates are null when there is nothing to divide by. */
    protected function withRates(array $row): array
    {
        $registrations = $row['active']['total'] + $row['withdrawn']['total'];

        return [
            ...$row,
            'registrations' => $registrations,
            'remaining' => $row['target'] - $row['counted']['total'],
            'achievement' => $this->rate($row['counted']['total'], $row['target']),
            'withdrawal_rate' => $this->rate($row['withdrawn']['total'], $registrations) ?? 0.0,
        ];
    }

    //--------------------------------------------------
    protected function rate(int $part, int $whole): ?float
    {
        return $whole > 0 ? $part * 100 / $whole : null;
    }

    //--------------------------------------------------
    protected function total(Collection $branches): array
    {
        $total = ['target' => $branches->sum('target')];
        foreach (['counted', 'active', 'staff', 'withdrawn'] as $group) {
            $total[$group] = $this->sumStages($branches->pluck($group));
        }

        return [
            ...$this->withRates($total),
            'staff_rate' => $this->rate($total['staff']['total'], $total['active']['total']) ?? 0.0,
            'excellent' => $branches->filter(fn (array $row) => $row['achievement'] >= self::EXCELLENT)->count(),
        ];
    }

    //--------------------------------------------------
    protected function sumStages(Collection $rows): array
    {
        $sum = [];
        foreach ([...self::STAGES, 'total'] as $stage) {
            $sum[$stage] = $rows->sum($stage);
        }

        return $sum;
    }

    //--------------------------------------------------
    /** Compared only when there are two regions or more. */
    protected function regions(Collection $branches): Collection
    {
        $regions = $branches->whereNotNull('region')->groupBy('region')->sortKeys();

        return $regions->count() < 2 ? collect() : $regions->map(fn (Collection $own, int $region) => [
            'name' => self::regionName($region),
            'branches' => $own->count(),
            'target' => $own->sum('target'),
            'students' => $own->sum('counted.total'),
            'achievement' => $this->rate($own->sum('counted.total'), $own->sum('target')),
        ])->values();
    }

    //--------------------------------------------------
    /** @return array<int, string> region number => its name and number of branches */
    protected function regionOptions(Collection $branches): array
    {
        return $branches->whereNotNull('region')->countBy('region')->sortKeys()
            ->map(fn (int $count, int $region) => self::regionName($region) . " ({$count})")
            ->all();
    }

    //--------------------------------------------------
    public static function regionName(int $region): string
    {
        // Named "Fourth region" in Arabic, so the first ten have their own translation
        return $region <= 10 ? __("Region {$region}") : __('Region :number', ['number' => $region]);
    }

    //--------------------------------------------------
    /** Exhibitions that brought students. */
    protected function exhibitions(Collection $branches): array
    {
        $exhibitions = [];

        foreach (self::EXHIBITIONS as $category => $name) {
            $rows = $branches->map(fn (array $branch) => ['name' => $branch['name'], 'stages' => $branch['exhibitions'][$category]]);
            $total = $this->sumStages($rows->pluck('stages'));

            if ($total['total'] > 0) {
                $exhibitions[] = [
                    'name' => __($name),
                    'rows' => $rows,
                    'total' => $total,
                    'share' => $this->rate($total['total'], $branches->sum('active.total')),
                    'with_students' => $rows->where('stages.total', '>', 0)->count(),
                    'top' => $rows->sortByDesc('stages.total')->first(),
                ];
            }
        }

        return $exhibitions;
    }

    //--------------------------------------------------
    /** @return Collection<string, array{name: string, total: int}> sources in use, the biggest first */
    protected function sources(Collection $branches): Collection
    {
        return collect([...self::SOURCES, '' => 'Not classified'])
            ->map(fn (string $name, string $category) => [
                'name' => __($name),
                'total' => $branches->sum(fn (array $branch) => $branch['sources'][$category] ?? 0),
            ])
            ->where('total', '>', 0)
            ->sortByDesc('total');
    }

    //--------------------------------------------------
    public static function achievementTone(?float $rate): string
    {
        return match (true) {
            $rate === null => 'none',
            $rate >= self::EXCELLENT => 'good',
            $rate >= self::MIDDLE => 'mid',
            default => 'bad',
        };
    }

    //--------------------------------------------------
    public static function withdrawalTone(float $rate): string
    {
        return match (true) {
            $rate <= self::WITHDRAWAL_LOW => 'good',
            $rate <= self::WITHDRAWAL_HIGH => 'mid',
            default => 'bad',
        };
    }
}
