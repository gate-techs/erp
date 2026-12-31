{{-- Shows, hides and arranges the columns of a ledger report. Every change is saved for the user at once. --}}
@use('Modules\Accounting\Support\LedgerColumns')
<div class="dropdown" data-columns-menu
     data-url="{{ route('accounting.reports.ledger.layout.save', $report) }}"
     data-error="{{ __('The layout could not be saved. Check the connection and try again.') }}">
    <button type="button" class="btn btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
        <i class="bx bx-columns me-1"></i> {{ __('Columns') }}
    </button>
    <div class="dropdown-menu dropdown-menu-end shadow columns-menu p-0">
        <div class="d-flex align-items-center justify-content-between px-3 py-2 border-bottom">
            <small class="text-muted">{{ __('Drag to arrange. Saved for you.') }}</small>
            <button type="button" class="btn btn-sm btn-link p-0" data-columns-reset>{{ __('Default') }}</button>
        </div>
        <ul class="list-unstyled mb-0 py-1">
            @foreach($layout['columns'] as $column)
                <li data-column="{{ $column }}" draggable="true">
                    <i class="bx bx-grid-vertical drag-handle" aria-hidden="true"></i>
                    <input type="checkbox" class="form-check-input m-0" id="column_{{ $column }}" @checked(!in_array($column, $layout['hidden'], true))>
                    <label class="flex-grow-1 cursor-pointer" for="column_{{ $column }}">{{ LedgerColumns::label($column) }}</label>
                    <button type="button" class="btn btn-icon btn-xs btn-text-secondary" data-move="-1" aria-label="{{ __('Move up') }}: {{ LedgerColumns::label($column) }}"><i class="bx bx-chevron-up"></i></button>
                    <button type="button" class="btn btn-icon btn-xs btn-text-secondary" data-move="1" aria-label="{{ __('Move down') }}: {{ LedgerColumns::label($column) }}"><i class="bx bx-chevron-down"></i></button>
                </li>
            @endforeach
        </ul>
    </div>
</div>
