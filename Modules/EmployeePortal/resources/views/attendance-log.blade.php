@extends('employeeportal::layouts.master')

@section('title', __('Attendance Log'))

@push('styles')
<style>
    .alog-page { padding: 16px 16px calc(var(--portal-bottom-nav-height, 80px) + 24px); }
    .alog-nav { display: flex; align-items: center; justify-content: space-between; margin-bottom: 16px; }
    .alog-nav h1 { font-size: 1.15rem; font-weight: 800; color: var(--portal-primary); margin: 0; }
    .alog-icon-btn { width: 40px; height: 40px; border-radius: 12px; background: #fff; border: 1px solid var(--portal-border-color);
        display: inline-flex; align-items: center; justify-content: center; color: var(--portal-primary); font-size: 1.4rem; text-decoration: none; }
    .alog-icon-btn.disabled { opacity: .35; pointer-events: none; }

    .alog-month { background: linear-gradient(135deg, var(--portal-primary), var(--portal-primary-light)); color: #fff;
        border-radius: 20px; padding: 16px; margin-bottom: 14px; }
    .alog-month-row { display: flex; align-items: center; justify-content: space-between; margin-bottom: 14px; }
    .alog-month-row .alog-icon-btn { background: rgba(255,255,255,.12); border-color: rgba(255,255,255,.18); color: #fff; }
    .alog-month-title { font-weight: 800; font-size: 1.05rem; }
    .alog-stats { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; }
    .alog-stat { background: rgba(255,255,255,.1); border-radius: 14px; padding: 10px 6px; text-align: center; }
    .alog-stat b { display: block; font-size: 1.15rem; font-weight: 800; }
    .alog-stat span { font-size: .72rem; opacity: .85; }
    .alog-stat.gold b { color: var(--portal-accent-gold); }

    .alog-tabs { display: flex; gap: 8px; overflow-x: auto; margin-bottom: 14px; padding-bottom: 2px; scrollbar-width: none; }
    .alog-tab { flex: 0 0 auto; padding: 8px 14px; border-radius: 999px; background: #fff; border: 1px solid var(--portal-border-color);
        color: var(--portal-text-muted); font-size: .82rem; font-weight: 700; text-decoration: none; }
    .alog-tab.active { background: var(--portal-primary); color: #fff; border-color: var(--portal-primary); }

    .alog-day { background: #fff; border-radius: 16px; border: 1px solid var(--portal-border-color); padding: 12px; margin-bottom: 10px;
        display: flex; gap: 12px; }
    .alog-day.today { border-color: var(--portal-accent); box-shadow: 0 0 0 2px rgba(254,174,44,.15); }
    .alog-date { flex: 0 0 52px; text-align: center; border-radius: 12px; background: var(--portal-bg); padding: 6px 0; align-self: flex-start; }
    .alog-date b { display: block; font-size: 1.25rem; font-weight: 800; color: var(--portal-primary); line-height: 1.1; }
    .alog-date span { font-size: .68rem; color: var(--portal-text-muted); }
    .alog-body { flex: 1; min-width: 0; }
    .alog-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 6px; }
    .alog-weekday { font-weight: 800; color: var(--portal-text-main); font-size: .92rem; }
    .alog-badge { font-size: .7rem; font-weight: 800; padding: 3px 9px; border-radius: 999px; white-space: nowrap; }
    .st-present { background: #DCFCE7; color: #15803D; }
    .st-late { background: #FEF3C7; color: #B45309; }
    .st-absent { background: #FEE2E2; color: #B91C1C; }
    .st-on_leave { background: #E0E7FF; color: #4338CA; }
    .st-holiday, .st-rest_day { background: #F1F5F9; color: #475569; }
    .st-half_day { background: #FFEDD5; color: #C2410C; }
    .st-no_record, .st-pending, .st-future { background: #F8FAFC; color: #94A3B8; }

    .alog-times { display: flex; gap: 8px; flex-wrap: wrap; }
    .alog-time { flex: 1 1 0; min-width: 90px; background: var(--portal-bg); border-radius: 10px; padding: 6px 8px; }
    .alog-time small { display: block; font-size: .66rem; color: var(--portal-text-muted); }
    .alog-time b { font-size: .86rem; color: var(--portal-text-main); direction: ltr; display: inline-block; }
    .alog-meta { margin-top: 6px; display: flex; flex-wrap: wrap; gap: 6px; font-size: .72rem; }
    .alog-meta span { color: var(--portal-text-muted); }
    .alog-meta .warn { color: #B45309; font-weight: 700; }
    .alog-meta .good { color: #15803D; font-weight: 700; }

    .alog-event { margin-top: 8px; border-radius: 10px; padding: 7px 10px; font-size: .78rem; display: flex; align-items: center; gap: 8px; }
    .alog-event i { font-size: 1.1rem; }
    .alog-event .ttl { font-weight: 800; }
    .alog-event .sub { color: var(--portal-text-muted); font-size: .72rem; }
    .alog-event .stat { margin-inline-start: auto; font-size: .68rem; font-weight: 800; white-space: nowrap; }
    .ev-leave { background: #EEF2FF; color: #3730A3; }
    .ev-leave.sick { background: #FEF2F2; color: #B91C1C; }
    .ev-perm { background: #FFF7ED; color: #9A3412; }
    .ev-holiday { background: #F1F5F9; color: #334155; }
    .stat-approved { color: #15803D; }
    .stat-rejected { color: #B91C1C; }
    .stat-pending, .stat-manager_approved { color: #B45309; }

    .alog-empty { text-align: center; color: var(--portal-text-muted); padding: 40px 10px; background: #fff; border-radius: 16px; }
    .alog-empty i { font-size: 2.4rem; display: block; margin-bottom: 6px; color: #CBD5E1; }
</style>
@endpush

@section('content')
@php
    $isAr = app()->getLocale() === 'ar';
    $backIcon = $isAr ? 'bx-right-arrow-alt' : 'bx-left-arrow-alt';
    // In RTL the "previous" month arrow points right
    $prevIcon = $isAr ? 'bx-chevron-right' : 'bx-chevron-left';
    $nextIcon = $isAr ? 'bx-chevron-left' : 'bx-chevron-right';
    $monthLabel = $month->locale(app()->getLocale())->translatedFormat('F Y');
    $q = fn ($extra = []) => array_filter(array_merge(['month' => $month->format('Y-m'), 'filter' => $filter !== 'all' ? $filter : null], $extra));

    $visibleDays = collect($days)->filter(function ($d) use ($filter) {
        return match ($filter) {
            'attendance'  => $d['check_in'] || $d['check_out'] || in_array($d['status'], ['present', 'late', 'absent', 'half_day'], true),
            'leaves'      => ! empty($d['leaves']),
            'permissions' => ! empty($d['permissions']),
            default       => true,
        };
    });
@endphp

<div class="alog-page">
    <div class="alog-nav">
        <a href="{{ route('portal.requests') }}" class="alog-icon-btn" title="{{ __('Back') }}"><i class="bx {{ $backIcon }}"></i></a>
        <h1>{{ __('Attendance Log') }}</h1>
        @include('employeeportal::components.notification-bell')
    </div>

    @if(! $employee)
        <div class="alog-empty">
            <i class="bx bx-user-x"></i>
            {{ __('Your account is not linked to an employee record. Please contact HR.') }}
        </div>
    @else
        <!-- Month switcher + monthly summary -->
        <div class="alog-month">
            <div class="alog-month-row">
                <a href="{{ route('portal.attendance.log', $q(['month' => $prevMonth])) }}" class="alog-icon-btn" title="{{ __('Previous Month') }}"><i class="bx {{ $prevIcon }}"></i></a>
                <div class="alog-month-title">{{ $monthLabel }}</div>
                <a href="{{ $nextMonth ? route('portal.attendance.log', $q(['month' => $nextMonth])) : '#' }}" class="alog-icon-btn {{ $nextMonth ? '' : 'disabled' }}" title="{{ __('Next Month') }}"><i class="bx {{ $nextIcon }}"></i></a>
            </div>
            <div class="alog-stats">
                <div class="alog-stat"><b>{{ $summary['present'] }}</b><span>{{ __('Attendance Days') }}</span></div>
                <div class="alog-stat gold"><b>{{ $summary['late'] }}</b><span>{{ __('Late Days') }}</span></div>
                <div class="alog-stat"><b>{{ $summary['absent'] }}</b><span>{{ __('Absent') }}</span></div>
                <div class="alog-stat"><b>{{ $summary['leave'] }}</b><span>{{ __('Leave Days') }}</span></div>
                <div class="alog-stat"><b>{{ $summary['permissions'] }}</b><span>{{ __('Permissions') }}</span></div>
                <div class="alog-stat gold"><b>{{ rtrim(rtrim(number_format($summary['hours'], 2), '0'), '.') }}</b><span>{{ __('Working Hours') }}</span></div>
            </div>
        </div>

        <!-- Filters -->
        <div class="alog-tabs">
            @foreach(['all' => __('All'), 'attendance' => __('Attendance'), 'leaves' => __('Leaves'), 'permissions' => __('Permissions')] as $key => $label)
                <a href="{{ route('portal.attendance.log', array_filter(['month' => $month->format('Y-m'), 'filter' => $key !== 'all' ? $key : null])) }}"
                   class="alog-tab {{ $filter === $key ? 'active' : '' }}">{{ $label }}</a>
            @endforeach
        </div>

        @forelse($visibleDays as $d)
            <div class="alog-day {{ $d['is_today'] ? 'today' : '' }}">
                <div class="alog-date">
                    <b>{{ $d['day_number'] }}</b>
                    <span>{{ $d['month_short'] }}</span>
                </div>
                <div class="alog-body">
                    <div class="alog-head">
                        <span class="alog-weekday">{{ $d['weekday'] }} @if($d['is_today'])<small class="text-warning">• {{ __('Today') }}</small>@endif</span>
                        <span class="alog-badge st-{{ $d['status'] }}">{{ $d['status_label'] }}</span>
                    </div>

                    @if($d['check_in'] || $d['check_out'])
                        <div class="alog-times">
                            <div class="alog-time">
                                <small><i class="bx bx-log-in-circle"></i> {{ __('Check In') }}</small>
                                <b>{{ $d['check_in'] ?? '--:--' }}</b>
                            </div>
                            <div class="alog-time">
                                <small><i class="bx bx-log-out-circle"></i> {{ __('Check Out') }}</small>
                                <b>{{ $d['check_out'] ?? '--:--' }}</b>
                            </div>
                        </div>
                        <div class="alog-meta">
                            @if($d['worked_hours'] > 0)
                                <span><i class="bx bx-time-five"></i> {{ rtrim(rtrim(number_format($d['worked_hours'], 2), '0'), '.') }} {{ __('hrs') }}</span>
                            @endif
                            @if($d['late_minutes'] > 0)
                                <span class="warn"><i class="bx bx-alarm-exclamation"></i> {{ __('Late') }} {{ $d['late_minutes'] }} {{ __('min') }}</span>
                            @endif
                            @if($d['early_minutes'] > 0)
                                <span class="warn"><i class="bx bx-run"></i> {{ __('Left Early') }} {{ $d['early_minutes'] }} {{ __('min') }}</span>
                            @endif
                            @if($d['overtime_min'] > 0)
                                <span class="good"><i class="bx bx-plus-circle"></i> {{ __('Overtime') }} {{ $d['overtime_min'] }} {{ __('min') }}</span>
                            @endif
                        </div>
                    @endif

                    @foreach($d['leaves'] as $l)
                        <div class="alog-event ev-leave {{ $l['type'] === 'sick' ? 'sick' : '' }}">
                            <i class="bx {{ $l['type'] === 'sick' ? 'bx-plus-medical' : 'bx-calendar-event' }}"></i>
                            <div>
                                <div class="ttl">{{ $l['type_label'] }}</div>
                                <div class="sub">{{ $l['range'] }} · {{ rtrim(rtrim(number_format($l['days'], 1), '0'), '.') }} {{ __('days') }}</div>
                            </div>
                            <span class="stat stat-{{ $l['status'] }}">{{ $l['status_label'] }}</span>
                        </div>
                    @endforeach

                    @foreach($d['permissions'] as $p)
                        <div class="alog-event ev-perm">
                            <i class="bx bx-timer"></i>
                            <div>
                                <div class="ttl">{{ $p['type_label'] }}</div>
                                <div class="sub" dir="ltr" style="text-align: start;">{{ $p['from'] }} → {{ $p['to'] }} · {{ rtrim(rtrim(number_format($p['hours'], 2), '0'), '.') }} {{ __('hrs') }}</div>
                            </div>
                            <span class="stat stat-{{ $p['status'] }}">{{ $p['status_label'] }}</span>
                        </div>
                    @endforeach

                    @if($d['holiday'])
                        <div class="alog-event ev-holiday">
                            <i class="bx bx-party"></i>
                            <div class="ttl">{{ $d['holiday'] }}</div>
                        </div>
                    @endif
                </div>
            </div>
        @empty
            <div class="alog-empty">
                <i class="bx bx-calendar-x"></i>
                {{ __('No records for this month.') }}
            </div>
        @endforelse
    @endif
</div>
@endsection
