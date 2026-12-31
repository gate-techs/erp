<span class="badge bg-label-{{ match ($line->status) { 'posted' => 'success', 'draft' => 'info', 'cancelled' => 'secondary', default => 'warning' } }}">{{ $line->status_label }}</span>
