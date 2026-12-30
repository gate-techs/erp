{{-- Title and path of a stock screen, with its messages. trail: label => url. The buttons are in the slot. --}}
@props(['title', 'icon', 'trail' => [], 'badge' => ''])

<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1 d-flex align-items-center gap-2">
            <i class="icon-base bx {{ $icon }} text-primary"></i>
            <span>{{ $title }}</span>
            {{ $badge }}
        </h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item">@can('inventory.dashboard.view')<a href="{{ route('inventory.dashboard') }}">{{ __('Inventory') }}</a>@else{{ __('Inventory') }}@endcan</li>
                @foreach($trail as $label => $url)
                    <li class="breadcrumb-item"><a href="{{ $url }}">{{ $label }}</a></li>
                @endforeach
                <li class="breadcrumb-item active">{{ $title }}</li>
            </ol>
        </nav>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">{{ $slot }}</div>
</div>

@if(session('success'))
    <div class="alert alert-success alert-dismissible mb-4" role="alert">
        <i class="icon-base bx bx-check-circle me-1"></i> {{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="{{ __('Close') }}"></button>
    </div>
@endif
@if(isset($errors) && $errors->any())
    <div class="alert alert-danger alert-dismissible mb-4" role="alert">
        <ul class="mb-0 ps-3">@foreach(array_unique($errors->all()) as $error)<li>{{ $error }}</li>@endforeach</ul>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="{{ __('Close') }}"></button>
    </div>
@endif
