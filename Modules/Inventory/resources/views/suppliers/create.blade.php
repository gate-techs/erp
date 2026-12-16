@extends('layouts/contentNavbarLayout')

@section('title', __('Add Supplier') . ' - ' . config('variables.templateName'))

@section('content')
@php $locale = app()->getLocale(); @endphp

<div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1 d-flex align-items-center gap-2">
            <i class="icon-base bx bx-plus-circle text-primary font-24"></i>
            <span>{{ __('Add Supplier') }}</span>
        </h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('inventory.dashboard') }}">{{ __('Inventory') }}</a></li>
                <li class="breadcrumb-item"><a href="{{ route('inventory.suppliers.index') }}">{{ __('Suppliers') }}</a></li>
                <li class="breadcrumb-item active">{{ __('Add Supplier') }}</li>
            </ol>
        </nav>
    </div>
    <a href="{{ route('inventory.suppliers.index', ['entity_id' => $selectedEntity?->id]) }}" class="btn btn-outline-secondary">
        <i class="icon-base bx bx-arrow-back me-1"></i> {{ __('Back') }}
    </a>
</div>

@if(isset($errors) && $errors->any())
    <div class="alert alert-danger alert-dismissible d-flex align-items-center mb-4" role="alert">
        <i class="icon-base bx bx-error-circle me-2 font-20"></i>
        <ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif

<div class="card shadow-sm border-0">
    <form method="POST" action="{{ route('inventory.suppliers.store') }}">
        @csrf
        <div class="card-body p-4">
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label fw-semibold">{{ __('Accounting Entity') }} <span class="text-danger">*</span></label>
                    <select name="entity_id" class="form-select select2" data-control="select2" required>
                        @foreach($entities as $entity)
                            <option value="{{ $entity->id }}" @selected(old('entity_id', $selectedEntity?->id) == $entity->id)>
                                {{ $entity->translate($locale)?->name ?? $entity->translate('ar')?->name ?? $entity->code }} ({{ $entity->code }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">{{ __('Supplier Code') }}</label>
                    <input type="text" name="code" class="form-control" value="{{ old('code', $suggestedCode) }}" required>
                </div>
                <div class="col-md-5">
                    <label class="form-label fw-semibold">{{ __('Supplier Name') }} <span class="text-danger">*</span></label>
                    <input type="text" name="name" class="form-control" value="{{ old('name') }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">{{ __('Phone') }}</label>
                    <input type="text" name="phone" class="form-control" value="{{ old('phone') }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">{{ __('Email') }}</label>
                    <input type="email" name="email" class="form-control" value="{{ old('email') }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">{{ __('Tax Number') }}</label>
                    <input type="text" name="tax_number" class="form-control" value="{{ old('tax_number') }}">
                </div>
                <div class="col-12">
                    <label class="form-label fw-semibold">{{ __('Address') }}</label>
                    <input type="text" name="address" class="form-control" value="{{ old('address') }}">
                </div>
                <div class="col-12">
                    <label class="form-label fw-semibold">{{ __('Notes') }}</label>
                    <textarea name="notes" rows="2" class="form-control">{{ old('notes') }}</textarea>
                </div>
                <div class="col-12">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="is_active" id="is_active" value="1" checked>
                        <label class="form-check-label fw-semibold" for="is_active">{{ __('Active') }}</label>
                    </div>
                </div>
            </div>
        </div>
        <div class="card-footer bg-transparent border-top py-3 d-flex justify-content-end gap-2">
            <a href="{{ route('inventory.suppliers.index', ['entity_id' => $selectedEntity?->id]) }}" class="btn btn-outline-secondary">{{ __('Cancel') }}</a>
            <button type="submit" class="btn btn-primary px-4"><i class="icon-base bx bx-save me-1"></i> {{ __('Save') }}</button>
        </div>
    </form>
</div>
@endsection
