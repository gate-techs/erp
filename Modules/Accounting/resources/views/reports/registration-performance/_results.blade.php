@php
    use Modules\Accounting\Services\RegistrationPerformanceService as Performance;

    $stages = Performance::STAGES;
    $view = 'accounting::reports.registration-performance.';
    $stageColors = array_combine($stages, ['var(--rp-tod)', 'var(--rp-pre)', 'var(--rp-kg1)', 'var(--rp-kg2)']);
    $percent = fn (?float $rate) => $rate === null ? '—' : number_format($rate, 2) . '%';
    $width = fn (?float $rate) => round(min(100, max(0, (float) $rate)), 1) . '%';
    $stageCells = fn (array $own) => array_map(fn (string $stage) => [$stage, $own[$stage]], $stages);
    $hasTarget = $total['target'] > 0;
    $counted = $total['counted'];
@endphp

@if($branches->isEmpty())
    <div class="rp-empty"><i class="bx bx-folder-open"></i><h3>{{ __('No registrations to show yet') }}</h3></div>
@else
{{-- Masthead --}}
<section class="rp-masthead">
    <div class="rp-kicker">{{ __('Academic year') }} <span dir="ltr">{{ $filters['year'] }}</span> · {{ $branches->count() === 1 ? $branches[0]['name'] : __('Branches: :count', ['count' => $branches->count()]) }}</div>
    <h2>{{ __('Overall registration performance') }}</h2>
    <p>
        @if(! $hasTarget)
            {!! __(':count students are registered this year. No target is set for it yet.', ['count' => '<b>' . number_format($counted['total']) . '</b>']) !!}
        @else
            {!! __(':count students are registered out of a target of :target this year.', ['count' => '<b>' . number_format($counted['total']) . '</b>', 'target' => '<b>' . number_format($total['target']) . '</b>']) !!}
            @if($total['remaining'] > 0)
                {!! __(':count students remain to reach the whole target.', ['count' => '<b>' . number_format($total['remaining']) . '</b>']) !!}
            @else
                {!! __('The whole target is exceeded by :count students.', ['count' => '<b>' . number_format(-$total['remaining']) . '</b>']) !!}
            @endif
        @endif
    </p>

    <div class="rp-ledger">
        <div>
            <div class="rp-lab">{{ __('Registered students') }}</div>
            @include($view . '_figure', ['value' => $counted['total']])
            <div class="rp-sub">{{ __('Without staff children') }}</div>
        </div>
        @if($hasTarget)
            <div style="--c: var(--rp-accent)">
                <div class="rp-lab">{{ __('Target') }}</div>
                @include($view . '_figure', ['value' => $total['target']])
                <div class="rp-sub">{{ __('All the branches shown') }}</div>
            </div>
            <div class="tone-{{ Performance::achievementTone($total['achievement']) }}">
                <div class="rp-lab">{{ __('Achievement') }}</div>
                @include($view . '_figure', ['value' => round($total['achievement'], 2), 'decimals' => 2, 'suffix' => '%'])
                <div class="rp-line"><i style="width: {{ $width($total['achievement']) }}"></i></div>
            </div>
            <div class="tone-bad">
                <div class="rp-lab">{{ __('Remaining') }}</div>
                @include($view . '_figure', ['value' => max(0, $total['remaining'])])
                <div class="rp-sub">{{ __('To reach the target') }}</div>
            </div>
        @endif
        <div>
            <div class="rp-lab">{{ __('With staff children') }}</div>
            @include($view . '_figure', ['value' => $total['active']['total']])
            <div class="rp-sub">{{ __(':count of them are staff children', ['count' => number_format($total['staff']['total'])]) }}</div>
        </div>
        <div>
            <div class="rp-lab">{{ __('Withdrawn students') }}</div>
            @include($view . '_figure', ['value' => $total['withdrawn']['total']])
            <div class="rp-sub">{{ __(':rate of all registrations', ['rate' => $percent($total['withdrawal_rate'])]) }}</div>
        </div>
        <div style="--c: var(--rp-accent-2)">
            <div class="rp-lab">{{ __('All registrations') }}</div>
            @include($view . '_figure', ['value' => $total['registrations']])
            <div class="rp-sub">{{ __('Active + withdrawn + staff') }}</div>
        </div>
        @if($hasTarget)
            <div class="tone-good">
                <div class="rp-lab">{{ __('Branches at :rate% or more', ['rate' => Performance::EXCELLENT]) }}</div>
                @include($view . '_figure', ['value' => $total['excellent']])
                <div class="rp-sub">{{ __('Out of :count', ['count' => $branches->count()]) }}</div>
            </div>
        @endif
        <div>
            <div class="rp-lab">{{ __('Active branches') }}</div>
            @include($view . '_figure', ['value' => $branches->count()])
            <div class="rp-sub">{{ __('In this report') }}</div>
        </div>
    </div>
</section>

{{-- By stage --}}
<section class="rp-sec">
    @include($view . '_head', ['title' => __('Students by stage'), 'sub' => __('The students counted towards the target')])
    @php($highest = max(1, ...array_values(array_intersect_key($counted, $stageColors))))
    <div class="rp-cols">
        @foreach($stageColors as $stage => $color)
            <div>
                <span class="rp-colvalue" data-count="{{ $counted[$stage] }}">{{ number_format($counted[$stage]) }}</span>
                <span class="rp-col" style="height: {{ max(2, round($counted[$stage] * 80 / $highest, 1)) }}%; background: {{ $color }}"></span>
            </div>
        @endforeach
    </div>
    <div class="rp-collabels">
        @foreach($stages as $stage)
            <div>{{ $stage }}<small>{{ $percent($counted['total'] ? $counted[$stage] * 100 / $counted['total'] : 0) }}</small></div>
        @endforeach
    </div>
</section>

{{-- Regions --}}
@if($regions->isNotEmpty())
    <section class="rp-sec">
        @include($view . '_head', ['title' => __('Comparison of the regions'), 'sub' => $regions->pluck('name')->implode(' · ')])
        <div class="rp-regions">
            @foreach($regions as $region)
                <div class="rp-region" style="--c: {{ ['var(--rp-kg1)', 'var(--rp-pre)', 'var(--rp-tod)', 'var(--rp-kg2)'][$loop->index % 4] }}">
                    <h4>{{ $region['name'] }}</h4>
                    <div class="rp-sub">{{ __('Branches: :count', ['count' => $region['branches']]) }} · {{ __('Target') }} {{ number_format($region['target']) }}</div>
                    @include($view . '_figure', ['value' => $region['students']])
                    <div class="rp-cap">{{ __('Registered') }} · {{ __('Achievement') }} {{ $percent($region['achievement']) }}</div>
                    <div class="rp-line"><i style="width: {{ $width($region['achievement']) }}"></i></div>
                </div>
            @endforeach
        </div>
    </section>
@endif

{{-- Branch tiles --}}
<section class="rp-sec">
    @include($view . '_head', [
        'title' => __('Branches'),
        'sub' => __('The column is the achievement, the mark on it is the target'),
        'legend' => [
            'good' => __(':rate% or more', ['rate' => Performance::EXCELLENT]),
            'mid' => Performance::MIDDLE . '–' . Performance::EXCELLENT . '%',
            'bad' => __('Less than :rate%', ['rate' => Performance::MIDDLE]),
        ],
    ])
    <div class="rp-tiles">
        @foreach($branches->sortByDesc(fn ($row) => [$row['achievement'], $row['counted']['total']]) as $row)
            <div class="rp-tile tone-{{ Performance::achievementTone($row['achievement']) }}">
                <div>
                    <div class="rp-tilename" title="{{ $row['name'] }}">{{ $row['name'] }}</div>
                    @include($view . '_figure', ['value' => $row['counted']['total']])
                    <div class="rp-sub">{{ $row['target'] ? __('Out of :count', ['count' => number_format($row['target'])]) : __('No target') }}</div>
                    <div class="rp-tilerate">{{ $percent($row['achievement']) }}</div>
                </div>
                <div class="rp-tilecol">
                    <i style="height: {{ $width($row['achievement']) }}"></i>
                    @if($row['achievement'] > 100)<span style="bottom: {{ round(10000 / $row['achievement'], 1) }}%"></span>@endif
                </div>
            </div>
        @endforeach
    </div>
</section>

{{-- Details of the branches --}}
<section class="rp-sec">
    @include($view . '_head', ['title' => __('Registration details by branch'), 'sub' => __('Active students without staff children')])
    <div class="rp-scroll" style="--th: var(--rp-band)">
        <table>
            <thead>
                <tr>
                    <th>#</th><th class="tx">{{ __('Branch') }}</th>
                    @foreach($stages as $stage)<th>{{ $stage }}</th>@endforeach
                    <th>{{ __('Total') }}</th><th>{{ __('Target') }}</th><th>{{ __('Difference') }}</th>
                    <th class="tx">{{ __('Discount rate') }}</th><th class="tx">{{ __('Note') }}</th><th>{{ __('Achievement') }}</th><th></th>
                </tr>
            </thead>
            <tbody>
                @foreach($branches as $row)
                    @php($isReached = $row['remaining'] <= 0)
                    <tr class="tone-{{ Performance::achievementTone($row['achievement']) }}">
                        <td class="sr">{{ $loop->iteration }}</td><td class="tx">{{ $row['name'] }}</td>
                        @foreach($stages as $stage)<td @class(['z' => ! $row['counted'][$stage]])>{{ number_format($row['counted'][$stage]) }}</td>@endforeach
                        <td><b>{{ number_format($row['counted']['total']) }}</b></td>
                        @if($row['target'])
                            <td>{{ number_format($row['target']) }}</td>
                            <td><span class="rp-pill {{ $isReached ? 'tone-good' : 'tone-bad' }}">{{ $isReached ? __('Target reached') : __(':count left to the target', ['count' => number_format($row['remaining'])]) }}</span></td>
                            <td class="tx note">{{ $isReached ? __('Target reached (0% discount)') : '⚠️ ' . __('Close: change the discount to 5%') }}</td>
                            <td class="tx note">{{ $isReached ? __('The target is complete') : __(':count students left, then the discount ends (0%)', ['count' => number_format($row['remaining'])]) }}</td>
                        @else
                            <td class="z">—</td><td class="z">—</td><td class="z">—</td><td class="z">—</td>
                        @endif
                        <td><b class="rp-tone">{{ $percent($row['achievement']) }}</b></td>
                        <td><div class="rp-mini"><i style="width: {{ $width($row['achievement']) }}"></i></div></td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td></td><td class="tx">{{ __('Total') }}</td>
                    @foreach($stages as $stage)<td>{{ number_format($counted[$stage]) }}</td>@endforeach
                    <td>{{ number_format($counted['total']) }}</td>
                    <td>{{ $hasTarget ? number_format($total['target']) : '—' }}</td>
                    <td class="{{ $total['remaining'] > 0 ? 'tone-bad' : 'tone-good' }}">@if($hasTarget)<span class="rp-tone">{{ $total['remaining'] > 0 ? __(':count left to the target', ['count' => number_format($total['remaining'])]) : __('Target reached') }}</span>@else — @endif</td>
                    <td></td><td></td><td>{{ $percent($total['achievement']) }}</td><td></td>
                </tr>
            </tfoot>
        </table>
    </div>
</section>

{{-- With staff children --}}
<section class="rp-sec">
    @include($view . '_head', ['title' => __('Registration with staff children'), 'sub' => __('All the active students')])
    @include($view . '_stages-table', ['color' => 'var(--rp-kg1-band)', 'rows' => $branches->map(fn ($row) => [$row['name'], $row['active']]), 'total' => $total['active']])
</section>

{{-- Staff children --}}
@if($total['staff']['total'] > 0)
    @php($withStaff = $branches->where('staff.total', '>', 0)->count())
    <section class="rp-sec">
        @include($view . '_head', ['title' => __('Registrations of staff children'), 'sub' => __('Not counted towards the target')])
        @include($view . '_strip', ['color' => 'var(--rp-kg1)', 'cells' => [
            [__('All staff children'), $total['staff']['total']],
            [__('Staff share of the active students'), round($total['staff_rate'], 2), 2, '%'],
            [__('Branches with staff children'), $withStaff],
            [__('Branches without staff children'), $branches->count() - $withStaff],
        ]])
        @include($view . '_strip', ['color' => 'var(--rp-kg1)', 'cells' => $stageCells($total['staff'])])
        @include($view . '_stages-table', ['color' => 'var(--rp-kg1-band)', 'rows' => $branches->map(fn ($row) => [$row['name'], $row['staff']]), 'total' => $total['staff']])
    </section>
@endif

{{-- Exhibitions --}}
@foreach($exhibitions as $exhibition)
    <section class="rp-sec">
        @include($view . '_head', ['title' => __('Registrations of :name', ['name' => $exhibition['name']]), 'sub' => __('The active students who came through :name', ['name' => $exhibition['name']])])
        @include($view . '_strip', ['color' => 'var(--rp-kg2)', 'cells' => [
            [__('All registrations of the exhibition'), $exhibition['total']['total']],
            [__('Their share of the active students'), round($exhibition['share'], 2), 2, '%'],
            [__('Branches with students from the exhibition'), $exhibition['with_students']],
            [__('Highest branch (:name)', ['name' => $exhibition['top']['name']]), $exhibition['top']['stages']['total']],
        ]])
        @include($view . '_strip', ['color' => 'var(--rp-kg2)', 'cells' => $stageCells($exhibition['total'])])
        @include($view . '_ranking', ['color' => 'var(--rp-kg2)', 'rows' => $exhibition['rows']->sortByDesc('stages.total')->map(fn ($row) => [$row['name'], $row['stages']['total'], number_format($row['stages']['total'])])->values()])
        @include($view . '_stages-table', ['color' => 'var(--rp-kg2-band)', 'rows' => $exhibition['rows']->map(fn ($row) => [$row['name'], $row['stages']]), 'total' => $exhibition['total']])
    </section>
@endforeach

{{-- Sources --}}
@if($sources->isNotEmpty())
    @php($top = $sources->first())
    <section class="rp-sec">
        @include($view . '_head', ['title' => __('Sources of registration'), 'sub' => __('The active students by category')])
        @include($view . '_strip', ['color' => 'var(--rp-accent)', 'cells' => [
            [__('Highest category (:name)', ['name' => $top['name']]), $top['total']],
            [__('Its share of the active students'), round($top['total'] * 100 / $sources->sum('total'), 2), 2, '%'],
            [__('Categories in use'), $sources->count()],
            [__('All the active students'), $sources->sum('total')],
        ]])
        @include($view . '_ranking', ['color' => 'var(--rp-accent)', 'rows' => $sources->map(fn ($source) => [$source['name'], $source['total'], number_format($source['total'])])->values()])
        <div class="rp-scroll" style="--th: var(--rp-pre-band)">
            <table>
                <thead>
                    <tr>
                        <th>#</th><th class="tx">{{ __('Branch') }}</th>
                        @foreach($sources as $source)<th>{{ $source['name'] }}</th>@endforeach
                        <th>{{ __('Total') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($branches as $row)
                        <tr>
                            <td class="sr">{{ $loop->iteration }}</td><td class="tx">{{ $row['name'] }}</td>
                            @foreach($sources as $category => $source)<td @class(['z' => empty($row['sources'][$category])])>{{ number_format($row['sources'][$category] ?? 0) }}</td>@endforeach
                            <td><b>{{ number_format($row['active']['total']) }}</b></td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td></td><td class="tx">{{ __('Total') }}</td>
                        @foreach($sources as $source)<td>{{ number_format($source['total']) }}</td>@endforeach
                        <td>{{ number_format($sources->sum('total')) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </section>
@endif

{{-- Withdrawals --}}
@if($total['withdrawn']['total'] > 0)
    <section class="rp-sec">
        @include($view . '_head', [
            'title' => __('Withdrawals follow-up'),
            'sub' => __('The rate is of all the registrations of the branch: active and withdrawn'),
            'legend' => [
                'good' => __('Low (:rate% or less)', ['rate' => Performance::WITHDRAWAL_LOW]),
                'mid' => __('Medium (:from%–:to%)', ['from' => Performance::WITHDRAWAL_LOW, 'to' => Performance::WITHDRAWAL_HIGH]),
                'bad' => __('High (more than :rate%)', ['rate' => Performance::WITHDRAWAL_HIGH]),
            ],
        ])
        @include($view . '_strip', ['color' => 'var(--rp-red)', 'cells' => [
            [__('All withdrawals'), $total['withdrawn']['total']],
            [__('Overall withdrawal rate'), round($total['withdrawal_rate'], 2), 2, '%'],
            [__('Branches without any withdrawal'), $branches->where('withdrawn.total', 0)->count(), 0, '', 'good'],
            [__('Branches with a withdrawal rate above :rate%', ['rate' => Performance::WITHDRAWAL_HIGH]), $branches->where('withdrawal_rate', '>', Performance::WITHDRAWAL_HIGH)->count(), 0, '', 'mid'],
        ]])
        @include($view . '_strip', ['color' => 'var(--rp-red)', 'cells' => $stageCells($total['withdrawn'])])
        @include($view . '_ranking', ['color' => 'var(--rp-red)', 'rows' => $branches->sortByDesc('withdrawal_rate')->map(fn ($row) => [
            $row['name'], $row['withdrawal_rate'], number_format($row['withdrawn']['total']) . ' · ' . $percent($row['withdrawal_rate']), Performance::withdrawalTone($row['withdrawal_rate']),
        ])->values()])
        @include($view . '_stages-table', [
            'color' => 'var(--rp-red-band)',
            'rows' => $branches->map(fn ($row) => [$row['name'], $row['withdrawn'], $percent($row['withdrawal_rate']), Performance::withdrawalTone($row['withdrawal_rate'])]),
            'total' => $total['withdrawn'],
            'last' => __('Withdrawal rate'),
            'lastTotal' => $percent($total['withdrawal_rate']),
        ])
    </section>
@endif
@endif

@can('accounting.reports.registration-performance.targets')
    @if($filters['year'])
        <div class="modal fade" id="rpTargets" tabindex="-1" aria-labelledby="rpTargetsTitle" aria-hidden="true">
            <div class="modal-dialog modal-dialog-scrollable">
                <form method="POST" action="{{ url()->current() }}" class="modal-content">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="year" value="{{ $filters['year'] }}">
                    <div class="modal-header">
                        <h5 class="modal-title" id="rpTargetsTitle">{{ __('Targets of :year', ['year' => $filters['year']]) }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                    </div>
                    <div class="modal-body">
                        <table class="table table-sm mb-0">
                            <thead><tr><th>{{ __('Branch') }}</th><th>{{ __('Region number') }}</th><th>{{ __('Target') }}</th></tr></thead>
                            <tbody>
                                @foreach($allBranches as $branch)
                                    <tr>
                                        <td class="align-middle">{{ $branch['name'] }}</td>
                                        <td><input type="number" min="1" max="99" class="form-control form-control-sm" name="branches[{{ $branch['id'] }}][region]" value="{{ $branch['region'] }}" aria-label="{{ __('Region number') }} - {{ $branch['name'] }}"></td>
                                        <td><input type="number" min="0" max="100000" class="form-control form-control-sm" name="branches[{{ $branch['id'] }}][target]" value="{{ $targets[$branch['id']] ?? '' }}" aria-label="{{ __('Target') }} - {{ $branch['name'] }}"></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                        <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
@endcan
