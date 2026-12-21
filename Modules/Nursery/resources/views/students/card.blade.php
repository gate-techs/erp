@php
    $ar = $tr['ar'] ?? null;
    $en = $tr['en'] ?? null;
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ __('Child Card') }} - {{ $student->student_name }}</title>
    <style>
        @page { size: 86mm 54mm; margin: 0; }
        * { box-sizing: border-box; }
        body { font-family: 'Cairo', 'Tajawal', 'Segoe UI', Tahoma, Arial, sans-serif; background: #eef2f6; margin: 0; padding: 30px; display: flex; flex-direction: column; align-items: center; gap: 16px; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .toolbar button { border: 0; border-radius: 8px; padding: 8px 18px; font-weight: 600; cursor: pointer; background: #1e3a5f; color: #fff; font-family: inherit; }
        .card { width: 86mm; height: 54mm; border-radius: 4mm; overflow: hidden; background: #fff; box-shadow: 0 6px 20px rgba(0,0,0,.12); display: flex; flex-direction: column; }
        .band { background: linear-gradient(135deg, #1e3a5f, #2f5d8a); color: #fff; padding: 2.5mm 4mm; display: flex; align-items: center; justify-content: space-between; }
        .band img { height: 9mm; background: #fff; border-radius: 2mm; padding: .5mm; }
        .band .n { font-size: 3.2mm; font-weight: 700; line-height: 1.2; }
        .band .b { font-size: 2.4mm; opacity: .85; }
        .body { flex: 1; display: flex; gap: 3mm; padding: 3mm 4mm; align-items: center; }
        .photo { width: 18mm; height: 22mm; border-radius: 2mm; border: .4mm solid #d1d5db; display: flex; align-items: center; justify-content: center; overflow: hidden; background: #f8fafc; flex-shrink: 0; }
        .photo img { width: 100%; height: 100%; object-fit: contain; }
        .info { font-size: 2.6mm; line-height: 1.55; color: #1f2937; min-width: 0; }
        .info .name { font-size: 3.4mm; font-weight: 700; color: #1e3a5f; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .info .en { font-size: 2.5mm; color: #6b7280; direction: ltr; }
        .info b { color: #6b7280; font-weight: 600; }
        .foot { background: #f1f5f9; font-size: 2.3mm; color: #475569; padding: 1.2mm 4mm; display: flex; justify-content: space-between; }
        @media print { body { background: #fff; padding: 0; } .toolbar { display: none; } .card { box-shadow: none; border-radius: 0; } }
    </style>
</head>
<body>
<div class="toolbar"><button type="button" onclick="window.print()">{{ __('Print') }}</button></div>
<div class="card">
    <div class="band">
        <div>
            <div class="n">{{ $nursery?->name }}</div>
            <div class="b">{{ $branch?->name }}</div>
        </div>
        <img src="{{ $logo }}" alt="">
    </div>
    <div class="body">
        <div class="photo"><img src="{{ $logo }}" alt=""></div>
        <div class="info">
            <div class="name">{{ $ar?->student_name ?? $student->student_name }}</div>
            @if ($en?->student_name && $en->student_name !== $ar?->student_name)<div class="en">{{ $en->student_name }}</div>@endif
            <div><b>{{ __('Class') }}:</b> {{ $student->classroom_name ?? '—' }}</div>
            <div><b>{{ __('Educational Stage') }}:</b> {{ $student->stage_name ?? '—' }}</div>
            <div><b>{{ __('Parent') }}:</b> {{ $parent?->name ?? '—' }} <span dir="ltr">{{ trim(($parent?->country_code ?? '') . ' ' . ($parent?->mobile ?? '')) }}</span></div>
        </div>
    </div>
    <div class="foot">
        <span>#{{ $student->id }}</span>
        <span>{{ $student->semester_name }}</span>
    </div>
</div>
</body>
</html>
