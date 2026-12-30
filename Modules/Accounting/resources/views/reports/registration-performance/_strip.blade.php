{{-- Row of small figures: cells of [label, value, decimals, suffix, tone] --}}
<div class="rp-strip" style="--c: {{ $color }}">
    @foreach($cells as $cell)
        <div @class(['tone-' . ($cell[4] ?? '') => isset($cell[4])])>
            <div class="rp-lab">{{ $cell[0] }}</div>
            @include('accounting::reports.registration-performance._figure', ['value' => $cell[1], 'decimals' => $cell[2] ?? 0, 'suffix' => $cell[3] ?? ''])
        </div>
    @endforeach
</div>
