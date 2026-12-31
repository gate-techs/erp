@foreach($columns as $column)
    @switch($column)
        @case('debit')
        @case('credit')
            <td class="text-end text-nowrap">{{ $line[$column] ? number_format($line[$column], 3) : '—' }}</td>
            @break
        @case('balance')
            <td class="text-end text-nowrap">{!! $balance($line['balance'], $line['is_debit_normal']) !!}</td>
            @break
        @default
            <td @class(['text-nowrap' => $column === 'date'])>{{ $line[$column] ?: '—' }}</td>
    @endswitch
@endforeach
