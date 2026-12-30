@php
    $left = round($invoice->total_amount - $invoice->paid_amount, 3);
    [$statusColor, $statusText] = match (true) {
        $invoice->status === 'draft' => ['dark', __('Draft')],
        $invoice->status === 'cancelled' => ['danger', __('Cancelled')],
        $invoice->total_amount < 0 => ['info', __('Return')],
        $left <= 0 => ['success', __('Paid')],
        $invoice->paid_amount > 0 => ['warning', __('Partially Paid')],
        default => ['danger', __('Unpaid')],
    };
@endphp
<span class="badge bg-label-{{ $statusColor }}">{{ $statusText }}</span>
