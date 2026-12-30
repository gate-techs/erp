{{-- Numbered bars, the longest first: rows of [name, value, text, tone] --}}
@php($longest = max(1, collect($rows)->max(1)))
<div class="rp-ranking" style="--c: {{ $color }}">
    @foreach($rows as $row)
        <div @class(['tone-' . ($row[3] ?? '') => isset($row[3])])>
            <span class="rp-n">{{ sprintf('%02d', $loop->iteration) }}</span>
            <span class="rp-name">{{ $row[0] }}</span>
            <span class="rp-track"><i style="width: {{ round($row[1] * 100 / $longest, 1) }}%"></i></span>
            <span class="rp-value" dir="ltr">{{ $row[2] }}</span>
        </div>
    @endforeach
</div>
