{{-- Print button of a report or a document with the list of print templates. "route" is the print route and "parameters" its route parameters. --}}
@props(['route', 'templates', 'orientation' => 'portrait', 'parameters' => [], 'label' => __('Print Report'), 'permission' => 'accounting.reports.print'])

@php
    $url = fn (array $template = []) => route($route, [
        ...request()->except('template_id'),
        ...$parameters,
        ...$template,
        'orientation' => $orientation,
    ]);
@endphp

@can($permission)
    <div class="btn-group">
        <a href="{{ $url() }}" target="_blank" class="btn btn-primary" data-report-print>
            <i class="bx bx-printer me-1"></i> {{ $label }}
        </a>
        <button type="button" class="btn btn-primary dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false">
            <span class="visually-hidden">{{ __('Template Options') }}</span>
        </button>
        <ul class="dropdown-menu dropdown-menu-end shadow">
            <li><h6 class="dropdown-header text-uppercase small">{{ __('Choose Print Template:') }}</h6></li>
            @forelse($templates as $template)
                <li>
                    <a class="dropdown-item d-flex align-items-center justify-content-between py-2" target="_blank" href="{{ $url(['template_id' => $template->id]) }}" data-report-print>
                        <span>
                            <i class="bx bx-file me-2 text-primary"></i> {{ $template->display_name }}
                            <small class="text-muted d-block ps-4">({{ $template->page_size }} - {{ ucfirst($template->orientation) }})</small>
                        </span>
                        @if($template->is_default)
                            <span class="badge bg-label-primary small">{{ __('Default') }}</span>
                        @endif
                    </a>
                </li>
            @empty
                <li><span class="dropdown-item text-muted">{{ __('No active templates') }}</span></li>
            @endforelse
        </ul>
    </div>
@endcan
