{{ number_format(abs($amount), 3) }} <small class="text-muted">{{ \Modules\Accounting\Support\LedgerColumns::side($amount, $isDebitNormal) }}</small>
