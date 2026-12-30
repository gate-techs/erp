@extends('layouts/contentNavbarLayout')

@section('title', __('Asset Categories') . ' - ' . config('variables.templateName'))

@section('content')
<div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3 mb-4">
    <div>
        <h4 class="fw-bold mb-1 d-flex align-items-center gap-2">
            <i class="icon-base bx bx-category text-primary font-24"></i>
            <span>{{ __('Asset Categories') }}</span>
        </h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('accounting.dashboard') }}">{{ __('Accounting') }}</a></li>
                <li class="breadcrumb-item"><a href="{{ route('accounting.fixed-assets.index') }}">{{ __('Fixed Assets') }}</a></li>
                <li class="breadcrumb-item active">{{ __('Asset Categories') }}</li>
            </ol>
        </nav>
    </div>
    @can('accounting.fixed-assets.create')
        <a href="{{ route('accounting.fixed-assets.categories.create') }}" class="btn btn-primary">
            <i class="icon-base bx bx-plus me-1"></i> {{ __('Add Asset Category') }}
        </a>
    @endcan
</div>

@if(session('success'))
    <div class="alert alert-success mb-4" role="alert">{{ session('success') }}</div>
@endif
@if($errors->any())
    <div class="alert alert-danger mb-4" role="alert">{{ $errors->first() }}</div>
@endif

<div class="card shadow-sm border-0">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th style="width: 50px;">#</th>
                    <th>{{ __('Asset Category') }}</th>
                    <th class="text-center">{{ __('Useful Life (Months)') }}</th>
                    <th>{{ __('Asset Account') }}</th>
                    <th class="text-center" style="width: 130px;">{{ __('Actions') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($categories as $category)
                    <tr>
                        <td class="text-muted">{{ $loop->iteration }}</td>
                        <td class="fw-semibold">{{ $category->name }}</td>
                        <td class="text-center">{{ $category->useful_life_months }}</td>
                        <td>
                            @forelse($category->accounts as $row)
                                <div><span class="text-muted">{{ $row->entity?->name }}:</span> <span class="font-monospace">{{ $row->assetAccount?->code }}</span></div>
                            @empty
                                —
                            @endforelse
                        </td>
                        <td class="text-center">
                            <div class="d-inline-flex gap-1">
                                @can('accounting.fixed-assets.edit')
                                    <a href="{{ route('accounting.fixed-assets.categories.edit', $category->id) }}" class="btn btn-sm btn-icon btn-outline-primary" title="{{ __('Edit') }}" aria-label="{{ __('Edit') }}"><i class="icon-base bx bx-edit-alt"></i></a>
                                @endcan
                                @can('accounting.fixed-assets.delete')
                                    <form method="POST" action="{{ route('accounting.fixed-assets.categories.destroy', $category->id) }}" onsubmit="return confirm(@js(__('Delete this asset category?')))">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-icon btn-outline-danger" title="{{ __('Delete') }}" aria-label="{{ __('Delete') }}"><i class="icon-base bx bx-trash"></i></button>
                                    </form>
                                @endcan
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted py-4">{{ __('No asset categories yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
