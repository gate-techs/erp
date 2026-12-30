{{-- A number that counts up: value, decimals, suffix --}}
<div class="rp-fig" data-count="{{ $value }}" data-decimals="{{ $decimals ?? 0 }}" data-suffix="{{ $suffix ?? '' }}">{{ number_format($value, $decimals ?? 0) }}{{ $suffix ?? '' }}</div>
