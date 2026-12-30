@php($colors = ['draft' => 'warning', 'posted' => 'success', 'reversed' => 'danger'])
<span class="badge bg-label-{{ $colors[$voucher['status']] ?? 'secondary' }}">{{ $voucher['status_name'] }}</span>
@if($voucher['is_settlement'])
    <span class="badge bg-label-info">{{ __('Settlement') }}</span>
@endif
