{{-- Students of each branch by stage: rows of [name, stages, last text, tone], and an optional last column --}}
<div class="rp-scroll" style="--th: {{ $color }}">
    <table>
        <thead>
            <tr>
                <th>#</th><th class="tx">{{ __('Branch') }}</th>
                @foreach($stages as $stage)<th>{{ $stage }}</th>@endforeach
                <th>{{ __('Total') }}</th>
                @isset($last)<th>{{ $last }}</th>@endisset
            </tr>
        </thead>
        <tbody>
            @foreach($rows as $row)
                <tr>
                    <td class="sr">{{ $loop->iteration }}</td><td class="tx">{{ $row[0] }}</td>
                    @foreach($stages as $stage)<td @class(['z' => ! $row[1][$stage]])>{{ number_format($row[1][$stage]) }}</td>@endforeach
                    <td><b>{{ number_format($row[1]['total']) }}</b></td>
                    @isset($last)<td class="tone-{{ $row[3] }}"><b class="rp-tone">{{ $row[2] }}</b></td>@endisset
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td></td><td class="tx">{{ __('Total') }}</td>
                @foreach($stages as $stage)<td>{{ number_format($total[$stage]) }}</td>@endforeach
                <td>{{ number_format($total['total']) }}</td>
                @isset($last)<td>{{ $lastTotal }}</td>@endisset
            </tr>
        </tfoot>
    </table>
</div>
