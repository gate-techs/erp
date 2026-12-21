@php
    $ar = $tr['ar'] ?? null;
    $en = $tr['en'] ?? null;
    $t = $ar ?? $en;
    $v = fn ($value) => filled($value) ? e($value) : '<span class="muted">—</span>';
    $statusLabel = (int) $student->status === 1 ? __('Enrollment Approved') : __('Under Review');
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ __('Student Data') }} - {{ $student->student_name }}</title>
    <style>
        @page { size: A4 portrait; margin: 12mm 14mm; }
        * { box-sizing: border-box; }
        body { font-family: 'Cairo', 'Tajawal', 'Segoe UI', Tahoma, Arial, sans-serif; background: #eef2f6; color: #1f2937; margin: 0; padding: 20px 0 40px; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .toolbar { max-width: 210mm; margin: 0 auto 14px; display: flex; justify-content: flex-end; gap: 8px; }
        .toolbar button { border: 0; border-radius: 8px; padding: 8px 18px; font-weight: 600; cursor: pointer; background: #1e3a5f; color: #fff; font-family: inherit; }
        .sheet { max-width: 210mm; margin: 0 auto; background: #fff; padding: 14mm; border-radius: 10px; box-shadow: 0 2px 14px rgba(0,0,0,.07); }
        .head { display: flex; align-items: center; justify-content: space-between; border-bottom: 3px solid #1e3a5f; padding-bottom: 12px; margin-bottom: 16px; }
        .head img { height: 64px; }
        .head h1 { margin: 0; font-size: 20px; color: #1e3a5f; }
        .head .sub { color: #6b7280; font-size: 13px; }
        h2 { font-size: 14px; background: #1e3a5f; color: #fff; padding: 6px 12px; border-radius: 6px; margin: 18px 0 8px; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        td { border: 1px solid #e5e7eb; padding: 7px 10px; vertical-align: top; }
        td.k { background: #f5f7fa; font-weight: 600; width: 22%; color: #374151; }
        .muted { color: #9ca3af; }
        .foot { margin-top: 22px; font-size: 11px; color: #9ca3af; text-align: center; }
        @media print { body { background: #fff; padding: 0; } .toolbar { display: none; } .sheet { box-shadow: none; padding: 0; border-radius: 0; } }
    </style>
</head>
<body>
<div class="toolbar"><button type="button" onclick="window.print()">{{ __('Print / Save PDF') }}</button></div>
<div class="sheet">
    <div class="head">
        <div>
            <h1>{{ __('Student Data') }}</h1>
            <div class="sub">{{ $nursery?->name }} — {{ $branch?->name }}</div>
        </div>
        <img src="{{ $logo }}" alt="">
    </div>

    <h2>{{ __('Student Information') }}</h2>
    <table>
        <tr><td class="k">{{ __('Student Name') }}</td><td>{!! $v($ar?->student_name) !!}</td><td class="k">{{ __('Name (English)') }}</td><td dir="ltr">{!! $v($en?->student_name) !!}</td></tr>
        <tr><td class="k">{{ __('ID') }}</td><td>#{{ $student->id }}</td><td class="k">{{ __('Civil ID') }}</td><td>{!! $v($student->civil_id) !!}</td></tr>
        <tr><td class="k">{{ __('Birth Date') }}</td><td>{!! $v($student->birth_date) !!}</td><td class="k">{{ __('Nationality') }}</td><td>{!! $v($t?->student_nationality) !!}</td></tr>
        <tr><td class="k">{{ __('Educational Stage') }}</td><td>{!! $v($student->stage_name) !!}</td><td class="k">{{ __('Class') }}</td><td>{!! $v($student->classroom_name) !!}</td></tr>
        <tr><td class="k">{{ __('Semester') }}</td><td>{!! $v($student->semester_name) !!}</td><td class="k">{{ __('Status') }}</td><td>{{ $statusLabel }}</td></tr>
    </table>

    <h2>{{ __('Father Information') }}</h2>
    <table>
        <tr><td class="k">{{ __('Name') }}</td><td>{!! $v($t?->father_name) !!}</td><td class="k">{{ __('Civil ID') }}</td><td>{!! $v($student->father_civil_id) !!}</td></tr>
        <tr><td class="k">{{ __('Mobile') }}</td><td dir="ltr">{!! $v($student->father_mobile ?: $t?->father_mobile) !!}</td><td class="k">{{ __('Email') }}</td><td dir="ltr">{!! $v($student->father_email_address ?: $t?->father_email_address) !!}</td></tr>
        <tr><td class="k">{{ __('Occupation') }}</td><td>{!! $v($t?->father_occupation) !!}</td><td class="k">{{ __('Workplace') }}</td><td>{!! $v($student->father_workplace ?: $t?->father_workplace) !!}</td></tr>
        <tr><td class="k">{{ __('Address') }}</td><td colspan="3">{!! $v(collect([$t?->father_address_area, $t?->father_address_block ? __('Block') . ' ' . $t->father_address_block : null, $t?->father_address_street ? __('Street') . ' ' . $t->father_address_street : null, $t?->father_address_building ? __('Building') . ' ' . $t->father_address_building : null])->filter()->implode(' - ')) !!}</td></tr>
    </table>

    <h2>{{ __('Mother Information') }}</h2>
    <table>
        <tr><td class="k">{{ __('Name') }}</td><td>{!! $v($t?->mother_name) !!}</td><td class="k">{{ __('Civil ID') }}</td><td>{!! $v($student->mother_civil_id) !!}</td></tr>
        <tr><td class="k">{{ __('Mobile') }}</td><td dir="ltr">{!! $v($student->mother_mobile ?: $t?->mother_mobile) !!}</td><td class="k">{{ __('Email') }}</td><td dir="ltr">{!! $v($student->mother_email_address ?: $t?->mother_email_address) !!}</td></tr>
        <tr><td class="k">{{ __('Occupation') }}</td><td>{!! $v($t?->mother_occupation) !!}</td><td class="k">{{ __('Workplace') }}</td><td>{!! $v($student->mother_workplace ?: $t?->mother_workplace) !!}</td></tr>
    </table>

    <h2>{{ __('Parent Account') }}</h2>
    <table>
        <tr><td class="k">{{ __('Name') }}</td><td>{!! $v($parent?->name) !!}</td><td class="k">{{ __('Phone Number') }}</td><td dir="ltr">{!! $v(trim(($parent?->country_code ?? '') . ' ' . ($parent?->mobile ?? ''))) !!}</td></tr>
        <tr><td class="k">{{ __('Email') }}</td><td colspan="3" dir="ltr">{!! $v($parent?->email) !!}</td></tr>
    </table>

    <h2>{{ __('Health Information') }}</h2>
    <table>
        @forelse ($diseases as $d)
            <tr><td class="k">{{ $d['name'] }}</td><td>{!! $v($d['medicine']) !!}</td></tr>
        @empty
            <tr><td class="muted">{{ __('No recorded diseases.') }}</td></tr>
        @endforelse
    </table>

    @if (filled($t?->notes_parent) || filled($student->parent_notes))
        <h2>{{ __('Notes') }}</h2>
        <table><tr><td>{{ $t?->notes_parent ?: $student->parent_notes }}</td></tr></table>
    @endif

    <div class="foot">{{ __('Printed on') }} {{ now()->format('Y-m-d H:i') }}</div>
</div>
</body>
</html>
