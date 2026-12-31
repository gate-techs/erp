{{-- Opens the tree of a statement to a level. The printed copy and the exported file follow it. --}}
<div class="d-flex flex-wrap align-items-center gap-2 mb-2" data-tree-tools>
    <span class="small fw-semibold text-heading">{{ __('Account Level') }}:</span>
    <div class="btn-group btn-group-sm" role="group" aria-label="{{ __('Account Level') }}">
        @foreach(range(1, 5) as $level)
            <button type="button" class="btn btn-outline-secondary" data-tree-level="{{ $level }}">{{ $level }}</button>
        @endforeach
        <button type="button" class="btn btn-outline-secondary" data-tree-level="0">{{ __('Expand All') }}</button>
    </div>
</div>
@include('accounting::reports._statement-assets')
