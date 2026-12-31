@if($summary)
    @include('accounting::reports.ledger._table')
@else
    <div class="card shadow-sm border-0">
        <div class="card-body text-center text-muted py-5">
            <i class="bx bx-user-pin d-block mb-2 font-24"></i>
            {{ __('Choose an account or a party to see its statement.') }}
        </div>
    </div>
@endif
