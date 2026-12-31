{{--
    Cells of a total row, whatever the order of the columns.
    $label    HTML of the first cell that is not an amount
    $amounts  amount column => HTML
--}}
@php($labelShown = false)
@foreach(\Modules\Accounting\Support\LedgerColumns::totalCells($columns) as $cell)
    @if(is_int($cell))
        <td colspan="{{ $cell }}">@if(!$labelShown){!! $label !!}@endif</td>
        @php($labelShown = true)
    @else
        <td class="text-end text-nowrap {{ $cell === 'balance' ? 'balance-cell' : '' }}">{!! $amounts[$cell] ?? '' !!}</td>
    @endif
@endforeach
