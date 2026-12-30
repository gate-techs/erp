@extends('layouts/contentNavbarLayout')

@section('title', ($category ? __('Edit Asset Category') : __('Add Asset Category')) . ' - ' . config('variables.templateName'))

@section('content')
@php
    $title = $category ? __('Edit Asset Category') : __('Add Asset Category');
    $fields = [
        'asset_account_id' => __('Asset Account'),
        'accumulated_depreciation_account_id' => __('Accumulated Depreciation Account'),
        'depreciation_expense_account_id' => __('Depreciation Expense Account'),
    ];
@endphp
<div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1">{{ $title }}</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('accounting.fixed-assets.index') }}">{{ __('Fixed Assets') }}</a></li>
                <li class="breadcrumb-item"><a href="{{ route('accounting.fixed-assets.categories.index') }}">{{ __('Asset Categories') }}</a></li>
                <li class="breadcrumb-item active">{{ $category?->name ?? $title }}</li>
            </ol>
        </nav>
    </div>
</div>

@if($errors->any())
    <div class="alert alert-danger mb-4" role="alert">
        <ul class="mb-0 ps-3">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif

<form method="POST" action="{{ $category ? route('accounting.fixed-assets.categories.update', $category->id) : route('accounting.fixed-assets.categories.store') }}">
    @csrf
    @if($category)
        @method('PUT')
    @endif

    <div class="card shadow-sm border-0 mb-4">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label fw-semibold" for="name_ar">{{ __('Name (Arabic)') }} <span class="text-danger">*</span></label>
                    <input type="text" name="name_ar" id="name_ar" class="form-control" dir="rtl" maxlength="150" value="{{ old('name_ar', $category?->name_ar) }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold" for="name_en">{{ __('Name (English)') }} <span class="text-danger">*</span></label>
                    <input type="text" name="name_en" id="name_en" class="form-control" dir="ltr" maxlength="150" value="{{ old('name_en', $category?->name_en) }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold" for="useful_life_months">{{ __('Useful Life (Months)') }} <span class="text-danger">*</span></label>
                    <input type="number" name="useful_life_months" id="useful_life_months" class="form-control" min="1" max="600" value="{{ old('useful_life_months', $category?->useful_life_months) }}" required>
                    <small class="text-muted">{{ __('For new assets only. The registered assets keep theirs.') }}</small>
                </div>
            </div>
        </div>
    </div>

    @foreach($entities as $row)
        @php $saved = $category?->accounts->firstWhere('entity_id', $row->entity->id); @endphp
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-header border-bottom py-3">
                <h6 class="card-title mb-0 fw-bold">{{ __('Accounts of :entity', ['entity' => $row->entity->name]) }}</h6>
            </div>
            <div class="card-body pt-3">
                <div class="row g-3">
                    @foreach($fields as $field => $label)
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="{{ $field }}_{{ $row->entity->id }}">{{ $label }}</label>
                            <select name="accounts[{{ $row->entity->id }}][{{ $field }}]" id="{{ $field }}_{{ $row->entity->id }}" class="form-select select2" data-control="select2" data-allow-clear="true" data-placeholder="{{ __('None') }}">
                                <option value="">{{ __('None') }}</option>
                                @foreach($row->accounts as $account)
                                    <option value="{{ $account->id }}" @selected(old("accounts.{$row->entity->id}.{$field}", $saved?->{$field}) == $account->id)>{{ $account->code }} — {{ $account->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach
                    <div class="col-md-6">
                        <label class="form-label fw-semibold" for="journal_id_{{ $row->entity->id }}">{{ __('Depreciation Journal') }}</label>
                        <select name="accounts[{{ $row->entity->id }}][journal_id]" id="journal_id_{{ $row->entity->id }}" class="form-select select2" data-control="select2" data-allow-clear="true" data-placeholder="{{ __('Default Journal') }}">
                            <option value="">{{ __('Default Journal') }}</option>
                            @foreach($row->journals as $journal)
                                <option value="{{ $journal->id }}" @selected(old("accounts.{$row->entity->id}.journal_id", $saved?->journal_id) == $journal->id)>{{ $journal->code }} — {{ $journal->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>
        </div>
    @endforeach

    <div class="d-flex justify-content-end gap-2">
        <a href="{{ route('accounting.fixed-assets.categories.index') }}" class="btn btn-outline-secondary">{{ __('Cancel') }}</a>
        <button type="submit" class="btn btn-primary"><i class="icon-base bx bx-save me-1"></i> {{ __('Save') }}</button>
    </div>
</form>
@endsection
