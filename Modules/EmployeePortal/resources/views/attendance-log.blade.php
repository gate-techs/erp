@extends('employeeportal::layouts.master')

@section('title', __('Attendance Log'))

@push('styles')
<style>
    .alog-page { padding: 16px 16px calc(var(--portal-bottom-nav-height, 80px) + 24px); }
    .alog-nav { display: flex; align-items: center; justify-content: space-between; margin-bottom: 14px; }
    .alog-nav h1 { font-size: 1.1rem; font-weight: 800; color: var(--portal-primary); margin: 0; }
    .alog-btn { width: 40px; height: 40px; border-radius: 12px; background: #fff; border: 1px solid var(--portal-border-color);
        display: inline-flex; align-items: center; justify-content: center; color: var(--portal-primary); font-size: 1.4rem; text-decoration: none; }

    /* Month switcher */
    .alog-month { background: #fff; border-radius: 18px; padding: 10px; display: flex; align-items: center; justify-content: space-between;
        box-shadow: 0 2px 10px rgba(0, 51, 75, .05); margin-bottom: 14px; }
    .alog-month .alog-btn { background: var(--portal-bg); border: 0; }
    .alog-month .alog-btn.disabled { opacity: .35; pointer-events: none; }
    .alog-month-title { font-weight: 800; color: var(--portal-primary); font-size: 1rem; }

    /* Summary */
    .alog-summary { background: linear-gradient(135deg, var(--portal-primary), var(--portal-primary-light)); color: #fff;
        border-radius: 22px; padding: 18px 10px 14px; margin-bottom: 16px; box-shadow: 0 8px 20px rgba(0, 51, 75, .18); }
    .alog-stats { display: grid; grid-template-columns: repeat(4, 1fr); }
    .alog-stat { text-align: center; }
    .alog-stat + .alog-stat { border-inline-start: 1px solid rgba(255, 255, 255, .15); }
    .alog-stat b { display: block; font-size: 1.35rem; font-weight: 800; line-height: 1.2; }
    .alog-stat span { font-size: .72rem; opacity: .85; }
    .alog-summary-foot { margin-top: 14px; padding-top: 10px; border-top: 1px solid rgba(255, 255, 255, .15);
        text-align: center; font-size: .8rem; font-weight: 700; opacity: .95; }

    /* Day card */
    .alog-day { background: #fff; border-radius: 18px; padding: 12px; margin-bottom: 10px; display: flex; align-items: center; gap: 12px;
        box-shadow: 0 2px 10px rgba(0, 51, 75, .05); }
    .alog-day.today { box-shadow: 0 0 0 2px rgba(254, 174, 44, .45); }
    .alog-date { flex: 0 0 50px; height: 54px; border-radius: 14px; background: var(--portal-bg); display: flex; flex-direction: column;
        align-items: center; justify-content: center; }
    .alog-date b { font-size: 1.2rem; font-weight: 800; color: var(--portal-primary); line-height: 1.1; }
    .alog-date span { font-size: .66rem; color: var(--portal-text-muted); }
    .alog-mid { flex: 1; min-width: 0; }
    .alog-times { display: flex; gap: 18px; }
    .alog-times small { display: block; font-size: .7rem; color: var(--portal-text-muted); }
    .alog-times b { font-size: .9rem; font-weight: 800; color: var(--portal-text-main); direction: ltr; display: inline-block; }
    .alog-note { font-size: .72rem; color: var(--portal-text-muted); margin-top: 4px; }
    .alog-note.warn { color: #B45309; font-weight: 700; }
    .alog-note.leave { color: #4338CA; font-weight: 700; font-size: .85rem; margin-top: 0; }
    .alog-note.sick { color: #B91C1C; }
    .alog-badge { font-size: .72rem; font-weight: 800; padding: 4px 12px; border-radius: 999px; white-space: nowrap; }
    .st-present { background: #DCFCE7; color: #15803D; }
    .st-late { background: #FEF3C7; color: #B45309; }
    .st-absent { background: #FEE2E2; color: #B91C1C; }
    .st-on_leave { background: #E0E7FF; color: #4338CA; }
    .st-half_day { background: #FFEDD5; color: #C2410C; }
    .st-holiday { background: #F1F5F9; color: #475569; }
    .st-pending, .st-no_record { background: #F8FAFC; color: #94A3B8; }

    .alog-empty { text-align: center; color: var(--portal-text-muted); padding: 40px 10px; background: #fff; border-radius: 18px; }
    .alog-empty i { font-size: 2.4rem; display: block; margin-bottom: 6px; color: #CBD5E1; }
</style>
@endpush

@section('content')
@php
    $isAr = app()->getLocale() === 'ar';
    $prevIcon = $isAr ? 'bx-chevron-right' : 'bx-chevron-left';
    $nextIcon = $isAr ? 'bx-chevron-left' : 'bx-chevron-right';
    $fmtNum = fn ($n, $dec = 2) => rtrim(rtrim(number_format((float) $n, $dec), '0'), '.');

    // Show only days that have something: a punch, absence, leave, permission or holiday.
    // In the "leaves" view (from "My Records"), only days with a leave.
    $visibleDays = collect($days)->filter(function ($d) use ($filter) {
        if ($filter === 'leaves') {
            return ! empty($d['leaves']);
        }
        if ($filter === 'permissions') {
            return ! empty($d['permissions']);
        }
        return $d['check_in'] || $d['check_out'] || ! empty($d['leaves']) || ! empty($d['permissions'])
            || $d['holiday'] || in_array($d['status'], ['present', 'late', 'absent', 'half_day', 'on_leave'], true);
    });
@endphp

<div class="alog-page">
    <div class="alog-nav">
        <a href="{{ route('portal.requests') }}" class="alog-btn" title="{{ __('Back') }}"><i class="bx {{ $isAr ? 'bx-right-arrow-alt' : 'bx-left-arrow-alt' }}"></i></a>
        <h1>{{ $filter === 'leaves' ? __('Leaves Log') : __('Attendance Log') }}</h1>
        @include('employeeportal::components.notification-bell')
    </div>

    @if(! $employee)
        <div class="alog-empty">
            <i class="bx bx-user-x"></i>
            {{ __('Your account is not linked to an employee record. Please contact HR.') }}
        </div>
    @else
        <!-- Month switcher -->
        <div class="alog-month">
            <a href="{{ route('portal.attendance.log', array_filter(['month' => $prevMonth, 'filter' => $filter !== 'all' ? $filter : null])) }}" class="alog-btn" title="{{ __('Previous Month') }}"><i class="bx {{ $prevIcon }}"></i></a>
            <div class="alog-month-title">{{ $month->locale(app()->getLocale())->translatedFormat('F Y') }}</div>
            <a href="{{ $nextMonth ? route('portal.attendance.log', array_filter(['month' => $nextMonth, 'filter' => $filter !== 'all' ? $filter : null])) : '#' }}" class="alog-btn {{ $nextMonth ? '' : 'disabled' }}" title="{{ __('Next Month') }}"><i class="bx {{ $nextIcon }}"></i></a>
        </div>

        <!-- Summary -->
        <div class="alog-summary">
            <div class="alog-stats">
                <div class="alog-stat"><b>{{ $summary['present'] }}</b><span>{{ __('Attendance Days') }}</span></div>
                <div class="alog-stat"><b>{{ $summary['late'] }}</b><span>{{ __('Late Days') }}</span></div>
                <div class="alog-stat"><b>{{ $summary['absent'] }}</b><span>{{ __('Absence Days') }}</span></div>
                <div class="alog-stat"><b>{{ $summary['leave'] }}</b><span>{{ __('Leave Days') }}</span></div>
            </div>
            <div class="alog-summary-foot">
                {{ __('Working Hours') }}: {{ $fmtNum($summary['hours']) }}
                &nbsp;•&nbsp;
                {{ __('Late Minutes') }}: {{ $summary['late_minutes'] }}
            </div>
        </div>

        <!-- Days -->
        @forelse($visibleDays as $d)
            @php
                $leave = $d['leaves'][0] ?? null;
                $hasPunch = $d['check_in'] || $d['check_out'];
            @endphp
            <div class="alog-day {{ $d['is_today'] ? 'today' : '' }}">
                <div class="alog-date">
                    <b>{{ $d['day_number'] }}</b>
                    <span>{{ $d['weekday'] }}</span>
                </div>

                <div class="alog-mid">
                    @if($hasPunch)
                        <div class="alog-times">
                            <div><small>{{ __('Check In') }}</small><b>{{ $d['check_in'] ?? '--:--' }}</b></div>
                            <div><small>{{ __('Check Out') }}</small><b>{{ $d['check_out'] ?? '--:--' }}</b></div>
                        </div>
                    @elseif($leave)
                        <div class="alog-note leave {{ $leave['type'] === 'sick' ? 'sick' : '' }}">
                            <i class="bx {{ $leave['type'] === 'sick' ? 'bx-plus-medical' : 'bx-calendar-event' }}"></i>
                            {{ $leave['type_label'] }}
                        </div>
                        <div class="alog-note">{{ $leave['status_label'] }}</div>
                    @elseif($d['holiday'])
                        <div class="alog-note leave" style="color: var(--portal-text-main);">{{ $d['holiday'] }}</div>
                    @else
                        <div class="alog-note">{{ __('No Record') }}</div>
                    @endif

                    @if($hasPunch && $leave)
                        <div class="alog-note leave {{ $leave['type'] === 'sick' ? 'sick' : '' }}" style="font-size:.72rem; margin-top:4px;">{{ $leave['type_label'] }} · {{ $leave['status_label'] }}</div>
                    @endif
                    @if($d['late_minutes'] > 0)
                        <div class="alog-note warn">{{ __('Late') }} {{ $d['late_minutes'] }} {{ __('min') }}</div>
                    @endif
                    @foreach($d['permissions'] as $p)
                        <div class="alog-note"><i class="bx bx-timer"></i> {{ $p['type_label'] }} <span dir="ltr">{{ $p['from'] }} - {{ $p['to'] }}</span> · {{ $p['status_label'] }}</div>
                    @endforeach
                </div>

                <span class="alog-badge st-{{ $d['status'] }}">{{ $d['status_label'] }}</span>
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
