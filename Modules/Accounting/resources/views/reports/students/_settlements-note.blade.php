{{-- Collections are money received only: says how much of the students' balances was settled another way. --}}
@if($settlements_total > 0)
    <p class="small text-muted" style="font-size: 11px; color: #64748b;">
        {{ __('Money received only. Another :amount of the students\' balances was settled without money in this period (fee refunds, discounts, settlements); the report by payment method lists it.', ['amount' => number_format($settlements_total, 3)]) }}
    </p>
@endif
