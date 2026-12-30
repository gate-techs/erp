@extends('layouts/contentNavbarLayout')

@php
    $title = __('Inventory Settings');
    $canEdit = auth()->user()->can('inventory.stock-settings.edit');
    $label = fn ($account) => "[{$account->code}] {$account->name}";
@endphp

@section('title', $title . ' - ' . config('variables.templateName'))

@section('content')
<x-inventory::stock-header :title="$title" icon="bx-cog">
    @can('accounting.posting-rules.view')
        <a href="{{ route('accounting.posting-rules.index', ['entity_id' => $selectedEntity?->id]) }}" class="btn btn-outline-secondary"><i class="icon-base bx bx-git-compare me-1"></i> {{ __('Account Routing Settings') }}</a>
    @endcan
    @if($entities->count() > 1)
        <form method="GET" id="entityForm" class="m-0" style="min-width: 220px">
            <select name="entity_id" id="settings_entity" class="form-select select2" data-control="select2" aria-label="{{ __('Accounting Entity') }}">
                @foreach($entities as $entity)<option value="{{ $entity->id }}" @selected($selectedEntity?->id === $entity->id)>{{ $entity->name }}</option>@endforeach
            </select>
        </form>
    @endif
</x-inventory::stock-header>

@if(!$selectedEntity)
    <div class="alert alert-info">{{ __('Please create an accounting entity first.') }}</div>
@else
<form method="POST" action="{{ route('inventory.stock-settings.update') }}">
    @csrf @method('PUT')
    <input type="hidden" name="entity_id" value="{{ $selectedEntity->id }}">
    <fieldset @disabled(!$canEdit)>
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-body">
                <h6 class="fw-bold">{{ __('Cost of what leaves the stock') }}</h6>
                <div class="row g-3">
                    @foreach(['average' => [__('Weighted average'), __('Every unit costs the average of what is in the warehouse.')], 'fifo' => [__('First in, first out'), __('The oldest purchase leaves first, at its own price.')]] as $method => [$name, $hint])
                        <div class="col-md-6">
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="cost_method" id="method_{{ $method }}" value="{{ $method }}" @checked(old('cost_method', $settings->cost_method) === $method)>
                                <label class="form-check-label fw-semibold" for="method_{{ $method }}">{{ $name }}</label>
                                <div class="form-text">{{ $hint }}</div>
                            </div>
                        </div>
                    @endforeach
                </div>
                <div class="form-text mt-2">{{ __('A change applies to what is posted after it. Posted documents keep their cost.') }}</div>
            </div>
        </div>

        {{-- The accounts are written once; the script below puts them in each of the many lists --}}
        @php $byId = $accounts->keyBy('id'); @endphp
        <template id="allAccounts">@foreach($accounts as $account)<option value="{{ $account->id }}">{{ $label($account) }}</option>@endforeach</template>
        <template id="costCenters">@foreach($costCenters as $center)<option value="{{ $center->id }}">{{ $center->name }}</option>@endforeach</template>
        <template id="assetAccounts">@foreach($accounts->where('account_type', \Modules\Accounting\Enums\AccountType::ASSET) as $account)<option value="{{ $account->id }}">{{ $label($account) }}</option>@endforeach</template>

        <div class="row g-4 mb-4">
            @foreach([
                ['warehouses', $warehouses, __('Inventory account of each warehouse'), __('What enters the warehouse debits it, and what leaves credits it.'), fn ($row) => $row->account_id, 'assetAccounts'],
                ['warehouse_centers', $warehouses, __('Cost center of each warehouse'), __('The entries of the warehouse carry it, unless the document has its own cost center.'), fn ($row) => $row->cost_center_id, 'costCenters'],
                ['categories', $categories, __('Expense account of each item category'), __('What is issued from the category debits it, unless the line or the issue reason has its own account.'), fn ($row) => $categoryAccounts[$row->id]['expense'] ?? null, 'allAccounts'],
                ['incomes', $categories, __('Sales income account of each item category'), __('What is sold from the category credits it, unless the line of the invoice has its own account.'), fn ($row) => $categoryAccounts[$row->id]['income'] ?? null, 'allAccounts'],
                ['costs', $categories, __('Cost of sales account of each item category'), __('The cost of what is sold from the category debits it.'), fn ($row) => $categoryAccounts[$row->id]['cost'] ?? null, 'allAccounts'],
            ] as [$field, $records, $heading, $hint, $chosen, $options])
                <div class="col-xl-6">
                    <div class="card shadow-sm border-0 h-100">
                        <div class="card-body">
                            <h6 class="fw-bold mb-1">{{ $heading }}</h6>
                            <p class="form-text">{{ $hint }}</p>
                            @foreach($records as $record)
                                @php $selected = (int) old("$field.{$record->id}", $chosen($record)); @endphp
                                <div class="row g-2 align-items-center mb-2">
                                    <label class="col-sm-5 col-form-label py-1" for="{{ $field }}_{{ $record->id }}">{{ $record->name }}</label>
                                    <div class="col-sm-7">
                                        <select name="{{ $field }}[{{ $record->id }}]" id="{{ $field }}_{{ $record->id }}" class="form-select select2" data-control="select2" data-allow-clear="true" data-placeholder="{{ $options === 'costCenters' ? __('None') : __('From the routing settings') }}" data-options="{{ $options }}">
                                            <option value="">{{ $options === 'costCenters' ? __('None') : __('From the routing settings') }}</option>
                                            @if($options === 'costCenters')@if($center = $costCenters->firstWhere('id', $selected))<option value="{{ $selected }}" selected>{{ $center->name }}</option>@endif
                                            @elseif($byId->has($selected))<option value="{{ $selected }}" selected>{{ $label($byId[$selected]) }}</option>@endif
                                        </select>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
        @if($canEdit)
            <div class="d-flex justify-content-end mb-4"><button type="submit" class="btn btn-primary px-4"><i class="icon-base bx bx-save me-1"></i> {{ __('Save Settings') }}</button></div>
        @endif
    </fieldset>
</form>

<div class="card shadow-sm border-0">
    <div class="card-header border-bottom d-flex align-items-center justify-content-between py-3">
        <div>
            <h6 class="mb-0 fw-bold">{{ __('Issue Reasons') }}</h6>
            <small class="text-muted">{{ __('For example: use in the classes, damaged, given to the staff. A reason with an account debits its issues to it.') }}</small>
        </div>
        @if($canEdit)<button type="button" class="btn btn-sm btn-primary" data-reason="{}"><i class="icon-base bx bx-plus me-1"></i> {{ __('Add') }}</button>@endif
    </div>
    <div class="table-responsive">
        <table class="table mb-0">
            <thead><tr><th>{{ __('Reason') }}</th><th>{{ __('Expense Account') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
            <tbody>
                @forelse($reasons as $reason)
                    <tr>
                        <td class="fw-semibold">{{ $reason->name }}</td>
                        <td>{{ $reason->account ? $label($reason->account) : __('From the item category') }}</td>
                        <td><span class="badge bg-label-{{ $reason->is_active ? 'success' : 'secondary' }}">{{ $reason->is_active ? __('Active') : __('Stopped') }}</span></td>
                        <td class="text-end">
                            @if($canEdit)
                                <button type="button" class="btn btn-sm btn-icon btn-text-secondary" aria-label="{{ __('Edit') }}" data-reason="{{ json_encode($reason->only(['id', 'name_ar', 'name_en', 'account_id', 'is_active'])) }}"><i class="icon-base bx bx-edit-alt"></i></button>
                                <form method="POST" action="{{ route('inventory.stock-settings.reasons.destroy', $reason->id) }}" class="d-inline" onsubmit="return confirm(@js(__('Delete this reason?')))">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-icon btn-text-danger" aria-label="{{ __('Delete') }}"><i class="icon-base bx bx-trash"></i></button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-center text-muted py-4">{{ __('No issue reasons yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@if($canEdit)
<div class="modal fade" id="reasonModal" tabindex="-1" aria-labelledby="reasonTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content" id="reasonForm">
            @csrf
            <input type="hidden" name="_method" value="POST">
            <input type="hidden" name="entity_id" value="{{ $selectedEntity->id }}">
            <div class="modal-header"><h5 class="modal-title" id="reasonTitle">{{ __('Issue Reason') }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button></div>
            <div class="modal-body">
                <div class="mb-3"><label class="form-label" for="reason_name_ar">{{ __('Name (Arabic)') }} <span class="text-danger">*</span></label><input type="text" name="name_ar" id="reason_name_ar" class="form-control" maxlength="150" required></div>
                <div class="mb-3"><label class="form-label" for="reason_name_en">{{ __('Name (English)') }}</label><input type="text" name="name_en" id="reason_name_en" class="form-control" maxlength="150" dir="ltr"></div>
                <div class="mb-3">
                    <label class="form-label" for="reason_account_id">{{ __('Expense Account') }}</label>
                    <select name="account_id" id="reason_account_id" class="form-select">
                        <option value="">{{ __('From the item category') }}</option>
                        @foreach($accounts as $account)<option value="{{ $account->id }}">{{ $label($account) }}</option>@endforeach
                    </select>
                </div>
                <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_active" id="reason_is_active" value="1"><label class="form-check-label" for="reason_is_active">{{ __('Active') }}</label></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button><button type="submit" class="btn btn-primary">{{ __('Save') }}</button></div>
        </form>
    </div>
</div>
@endif
@endif
@endsection

@section('page-script')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const $ = window.jQuery;
    document.querySelectorAll('select[data-options]').forEach(select => {
        const chosen = select.value;
        select.querySelectorAll('option:not([value=""])').forEach(option => option.remove());
        select.append(document.getElementById(select.dataset.options).content.cloneNode(true));
        select.value = chosen;
        $(select).trigger('change.select2');
    });
    $('#settings_entity').on('change', () => document.getElementById('entityForm').submit());

    const form = document.getElementById('reasonForm');
    if (!form) return;
    const url = @json(route('inventory.stock-settings.reasons.store'));
    const account = $('#reason_account_id').select2({ theme: 'bootstrap-5', width: '100%', dir: document.documentElement.dir || 'ltr', dropdownParent: $('#reasonModal') });

    document.querySelectorAll('[data-reason]').forEach(button => button.addEventListener('click', () => {
        const reason = JSON.parse(button.dataset.reason);
        form.action = reason.id ? `${url}/${reason.id}` : url;
        form.elements._method.value = reason.id ? 'PUT' : 'POST';
        form.elements.name_ar.value = reason.name_ar || '';
        form.elements.name_en.value = reason.name_en || '';
        form.elements.is_active.checked = reason.id ? reason.is_active : true;
        account.val(String(reason.account_id || '')).trigger('change');
        window.bootstrap.Modal.getOrCreateInstance(document.getElementById('reasonModal')).show();
    }));
});
</script>
@endsection
