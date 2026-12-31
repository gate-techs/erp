<div class="d-flex align-items-center justify-content-between gap-3">
    <div>
        <span class="d-inline-block transition-transform toggle-arrow me-2 text-secondary"><i class="bx bx-chevron-left font-18"></i></span>
        <span class="fw-semibold text-dark">{{ $group['title'] }}</span>
        @if($group['note'])
            <small class="text-muted ms-1">{{ Str::limit($group['note'], 90) }}</small>
        @endif
        <small class="text-muted ms-1">({{ number_format($group['count']) }} {{ __('movements') }})</small>
        @if($filters['group_by'] === 'entry')
            <a href="{{ route('accounting.journal-entries.show', $group['key']) }}" target="_blank" class="ms-2" title="{{ __('Open the journal entry') }}"><i class="bx bx-link-external font-14"></i></a>
        @elseif(($group['statement'] ?? null) && $canOpenStatement)
            <a href="{{ route('accounting.reports.account-statement', [...$openWith, ...$group['statement']]) }}" target="_blank" class="ms-2" title="{{ __('Account Statement') }}"><i class="bx bx-file font-14"></i></a>
        @endif
    </div>
    @if($filters['group_by'] !== 'entry')
        <div class="text-muted text-nowrap">
            {{ __('Initial Balance:') }} <strong class="text-dark ms-1">{!! $balance($group['opening'], $group['is_debit_normal']) !!}</strong>
        </div>
    @endif
</div>
