{{-- Cells of one movement. Its entry opens from its number and from its amounts. --}}
@php($entryUrl = route('accounting.journal-entries.show', $line['entry_id']))
@foreach($columns as $column)
    @switch($column)
        @case('date')
            <td class="text-secondary text-nowrap">{{ $line['date'] }}</td>
            @break
        @case('entry')
            <td><a href="{{ $entryUrl }}" target="_blank" class="fw-semibold">{{ $line['entry'] }}</a></td>
            @break
        @case('account')
            <td class="text-secondary">
                @if($canOpenStatement && $line['account'])
                    <a href="{{ route('accounting.reports.account-statement', [...$openWith, 'account_id' => $line['account_id']]) }}" target="_blank" class="text-body">{{ $line['account'] }}</a>
                @else
                    {{ $line['account'] ?? '—' }}
                @endif
            </td>
            @break
        @case('party')
            <td class="text-secondary">
                @if($canOpenStatement && $line['party_key'])
                    <a href="{{ route('accounting.reports.account-statement', [...$openWith, 'party' => $line['party_key']]) }}" target="_blank" class="text-body">{{ $line['party'] }}</a>
                @else
                    {{ $line['party'] ?: '—' }}
                @endif
            </td>
            @break
        @case('description')
            <td class="line-desc">{{ $line['description'] ?: '—' }}</td>
            @break
        @case('debit')
        @case('credit')
            <td class="text-end text-nowrap">
                @if($line[$column])
                    <a href="{{ $entryUrl }}" target="_blank" class="text-body" title="{{ __('Open the journal entry') }}">{{ number_format($line[$column], 3) }}</a>
                @else
                    —
                @endif
            </td>
            @break
        @case('balance')
            <td class="text-end text-dark balance-cell">@include('accounting::reports.ledger._balance', ['amount' => $line['balance'], 'isDebitNormal' => $line['is_debit_normal']])</td>
            @break
        @default
            <td class="text-secondary">{{ $line[$column] ?: '—' }}</td>
    @endswitch
@endforeach
