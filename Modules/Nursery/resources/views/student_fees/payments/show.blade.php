@extends('layouts/contentNavbarLayout')

@php
    $isPaid = (bool) $payment->is_paid;
    $statusLabel = $isPaid ? __('Paid') : __('Unpaid');
    $statusRaw = $payment->payment_status ?: ($isPaid ? 'PAID' : 'UNPAID');
    $amountStr = 'KWD ' . number_format((float) $payment->amount, 2);
    $dateStr = $payment->payment_date ? $payment->payment_date->format('Y-m-d') : '-';
    $createdStr = $payment->payment_date ? $payment->payment_date->format('d-m-Y') : ($payment->created_at ? $payment->created_at->format('d-m-Y') : '-');
    $canManage = auth()->user()->can('academic.student-fees.payments.create') || auth()->user()->can('academic.student-fees.create');
@endphp

@section('title', __('Payment Receipt') . ' #' . $payment->id . ' - ' . config('variables.templateName'))

@section('page-style')
<style>
    .receipt-kpi-card {
        border: 1px solid #e6e8ec;
        border-radius: 12px;
        background: #fff;
    }
    .receipt-kpi-icon {
        width: 44px;
        height: 44px;
        border-radius: 10px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .receipt-detail-box {
        border: 1px solid #e6e8ec;
        border-radius: 10px;
        padding: 14px 16px;
        background: #fff;
        height: 100%;
    }
    @media print {
        .layout-menu,
        .layout-navbar,
        .content-footer,
        .no-print {
            display: none !important;
        }
        .layout-page {
            padding: 0 !important;
            margin: 0 !important;
        }
        .content-wrapper,
        .container-xxl {
            padding: 0 !important;
            max-width: 100% !important;
        }
        .card {
            box-shadow: none !important;
            border: 1px solid #ddd !important;
        }
    }
</style>
@endsection

@section('content')
<!-- Top Header Bar -->
<div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4 no-print">
    <div class="d-flex align-items-center gap-3">
        <a href="{{ route('academic.student-fees.payments.index', $studentFee->id) }}" class="btn btn-icon btn-sm btn-label-secondary rounded-circle" title="{{ __('Back') }}">
            <i class="icon-base bx bx-arrow-back font-18"></i>
        </a>
        <div>
            <h5 class="fw-bold mb-0 text-heading">{{ __('Financial Payments') }}</h5>
            <small class="text-muted">
                <i class="icon-base bx bx-receipt font-14 me-1"></i>{{ __('Payment Receipt') }} #{{ $payment->id }}
            </small>
        </div>
    </div>

    <div class="d-flex align-items-center gap-2">
        @if ($canManage && !$isPaid)
            <button type="button" id="btnEditReceipt" class="btn btn-primary d-flex align-items-center gap-1 shadow-sm">
                <i class="icon-base bx bx-edit font-16"></i>
                <span>{{ __('Edit') }}</span>
            </button>
        @endif
        <button type="button" class="btn btn-label-secondary d-flex align-items-center gap-1" onclick="window.print()">
            <i class="icon-base bx bx-printer font-16"></i>
            <span>{{ __('Print') }}</span>
        </button>
    </div>
</div>

<!-- 4 KPI Cards -->
<div class="row g-3 mb-4">
    <!-- Payment Date -->
    <div class="col-12 col-sm-6 col-lg-3">
        <div class="receipt-kpi-card p-3 d-flex align-items-center gap-3 h-100">
            <div class="receipt-kpi-icon bg-label-warning text-warning">
                <i class="icon-base bx bx-calendar font-22"></i>
            </div>
            <div>
                <small class="text-muted d-block">{{ __('Payment Date') }}</small>
                <span class="fw-bold text-heading fs-6" dir="ltr">{{ $dateStr }}</span>
            </div>
        </div>
    </div>

    <!-- Payment Method -->
    <div class="col-12 col-sm-6 col-lg-3">
        <div class="receipt-kpi-card p-3 d-flex align-items-center gap-3 h-100">
            <div class="receipt-kpi-icon bg-label-info text-info">
                <i class="icon-base bx bx-credit-card font-22"></i>
            </div>
            <div>
                <small class="text-muted d-block">{{ __('Payment Method') }}</small>
                <span class="fw-bold text-heading fs-6">{{ $payment->payment_method ?: '-' }}</span>
            </div>
        </div>
    </div>

    <!-- Payment Status -->
    <div class="col-12 col-sm-6 col-lg-3">
        <div class="receipt-kpi-card p-3 d-flex align-items-center gap-3 h-100">
            <div class="receipt-kpi-icon {{ $isPaid ? 'bg-label-success text-success' : 'bg-label-danger text-danger' }}">
                <i class="icon-base bx {{ $isPaid ? 'bx-check-circle' : 'bx-error' }} font-22"></i>
            </div>
            <div>
                <small class="text-muted d-block mb-1">{{ __('Payment Status') }}</small>
                <span class="badge {{ $isPaid ? 'bg-label-success' : 'bg-label-danger' }} fw-semibold px-2 py-1">
                    <i class="icon-base bx {{ $isPaid ? 'bx-check' : 'bx-error' }} font-14 me-1"></i>{{ $statusLabel }}
                </span>
            </div>
        </div>
    </div>

    <!-- Amount -->
    <div class="col-12 col-sm-6 col-lg-3">
        <div class="receipt-kpi-card p-3 d-flex align-items-center gap-3 h-100">
            <div class="receipt-kpi-icon bg-label-primary text-primary">
                <i class="icon-base bx bx-dollar font-22"></i>
            </div>
            <div>
                <small class="text-muted d-block">{{ __('Amount') }}</small>
                <span class="fw-bold text-heading fs-6" dir="ltr">{{ $amountStr }}</span>
            </div>
        </div>
    </div>
</div>

<!-- Main Receipt Card -->
<div class="card shadow-sm border-0">
    <!-- Receipt Header -->
    <div class="card-header border-bottom py-3 d-flex flex-wrap align-items-center justify-content-between gap-3">
        <div class="d-flex align-items-center gap-3">
            <div class="receipt-kpi-icon bg-label-primary text-primary">
                <i class="icon-base bx bx-receipt font-22"></i>
            </div>
            <div>
                <div class="d-flex align-items-center gap-2">
                    <h5 class="fw-bold mb-0 text-heading">{{ __('Payment Receipt') }}</h5>
                    <span class="badge bg-label-primary fw-bold">#{{ $payment->id }}</span>
                </div>
                <small class="text-muted">{{ __('Created on:') }} <span dir="ltr">{{ $createdStr }}</span></small>
            </div>
        </div>

        <div class="d-flex align-items-center gap-3">
            <span class="badge {{ $isPaid ? 'bg-label-success' : 'bg-label-danger' }} fw-semibold px-3 py-2">
                <i class="icon-base bx {{ $isPaid ? 'bx-check-circle' : 'bx-error' }} font-14 me-1"></i>{{ $statusLabel }}
            </span>
            <div class="text-end">
                <small class="text-muted d-block">{{ __('Total Amount') }}</small>
                <h5 class="fw-bold mb-0 text-primary" dir="ltr">{{ $amountStr }}</h5>
            </div>
        </div>
    </div>

    <div class="card-body p-4">
        <!-- Payment Details Section -->
        <h6 class="fw-bold text-heading mb-3 d-flex align-items-center gap-2">
            <i class="icon-base bx bx-file text-primary font-18"></i>
            <span>{{ __('Payment Details') }}</span>
        </h6>

        <div class="row g-3 mb-4">
            <div class="col-12 col-md-4">
                <div class="receipt-detail-box">
                    <small class="text-muted d-block mb-1">
                        <i class="icon-base bx bx-credit-card me-1"></i>{{ __('Payment Method') }}
                    </small>
                    <div class="fw-semibold text-heading">{{ $payment->payment_method ?: '-' }}</div>
                </div>
            </div>

            <div class="col-12 col-md-4">
                <div class="receipt-detail-box">
                    <small class="text-muted d-block mb-1">
                        <i class="icon-base bx bx-info-circle me-1"></i>{{ __('Payment Status') }}
                    </small>
                    <div class="fw-semibold text-heading">{{ $statusRaw }}</div>
                </div>
            </div>

            <div class="col-12 col-md-4">
                <div class="receipt-detail-box">
                    <small class="text-muted d-block mb-1">
                        <i class="icon-base bx bx-key me-1"></i>{{ __('Invoice Key') }}
                    </small>
                    <div class="fw-semibold text-heading font-monospace" dir="ltr">{{ $payment->invoice_key ?: '-' }}</div>
                </div>
            </div>

            @if ($payment->payment_id || $payment->transaction_id || $payment->ref_id || $payment->track_id)
                <div class="col-12 col-md-3">
                    <div class="receipt-detail-box">
                        <small class="text-muted d-block mb-1">{{ __('Payment ID') }}</small>
                        <div class="fw-semibold text-heading font-monospace" dir="ltr">{{ $payment->payment_id ?: '-' }}</div>
                    </div>
                </div>
                <div class="col-12 col-md-3">
                    <div class="receipt-detail-box">
                        <small class="text-muted d-block mb-1">{{ __('Transaction ID') }}</small>
                        <div class="fw-semibold text-heading font-monospace" dir="ltr">{{ $payment->transaction_id ?: '-' }}</div>
                    </div>
                </div>
                <div class="col-12 col-md-3">
                    <div class="receipt-detail-box">
                        <small class="text-muted d-block mb-1">{{ __('Reference ID') }}</small>
                        <div class="fw-semibold text-heading font-monospace" dir="ltr">{{ $payment->ref_id ?: '-' }}</div>
                    </div>
                </div>
                <div class="col-12 col-md-3">
                    <div class="receipt-detail-box">
                        <small class="text-muted d-block mb-1">{{ __('Track ID') }}</small>
                        <div class="fw-semibold text-heading font-monospace" dir="ltr">{{ $payment->track_id ?: '-' }}</div>
                    </div>
                </div>
            @endif
        </div>

        <hr class="my-4">

        <!-- Payment Summary Section -->
        <h6 class="fw-bold text-heading mb-3 d-flex align-items-center gap-2">
            <i class="icon-base bx bx-list-ul text-primary font-18"></i>
            <span>{{ __('Payment Summary') }}</span>
        </h6>

        <div class="table-responsive border rounded mb-4">
            <table class="table align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>{{ __('Description') }}</th>
                        <th class="text-center">{{ __('Payment ID') }}</th>
                        <th class="text-center">{{ __('Payment Method') }}</th>
                        <th class="text-end">{{ __('Amount') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>
                            <div class="fw-semibold text-heading">{{ __('Student Fee Payment') }}</div>
                            <small class="text-muted">{{ __('Transaction') }} #{{ $payment->id }} — {{ $studentFee->student?->name ?? '' }}</small>
                        </td>
                        <td class="text-center">
                            <span class="badge bg-label-primary fw-semibold">#{{ $payment->id }}</span>
                        </td>
                        <td class="text-center">
                            <span class="badge bg-label-secondary">{{ $payment->payment_method ?: '-' }}</span>
                        </td>
                        <td class="text-end fw-bold text-heading" dir="ltr">{{ $amountStr }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Totals Box -->
        <div class="row justify-content-end">
            <div class="col-12 col-md-5 col-lg-4">
                <div class="border rounded p-3 bg-light">
                    <div class="d-flex justify-content-between align-items-center pb-2 mb-2 border-bottom border-dashed">
                        <span class="text-muted">{{ __('Subtotal') }}</span>
                        <span class="fw-semibold text-heading" dir="ltr">{{ $amountStr }}</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="fw-bold text-heading">{{ __('Total Amount') }}</span>
                        <span class="fw-bold text-primary fs-5" dir="ltr">{{ $amountStr }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@if ($canManage && !$isPaid)
<!-- Offcanvas: Edit Payment -->
<div class="offcanvas {{ app()->getLocale() === 'ar' ? 'offcanvas-start' : 'offcanvas-end' }} shadow-lg no-print" tabindex="-1" id="editReceiptOffcanvas" style="width: 480px; max-width: 95vw;">
    <div class="offcanvas-header border-bottom py-3 px-4">
        <h5 class="offcanvas-title fw-bold text-heading d-flex align-items-center gap-2 mb-0">
            <i class="icon-base bx bx-edit text-primary"></i>
            <span>{{ __('Edit Payment') }} #{{ $payment->id }}</span>
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>

    <div class="offcanvas-body p-4">
        <form id="editReceiptForm" method="POST" action="{{ route('academic.student-fees.payments.update', ['id' => $studentFee->id, 'paymentId' => $payment->id]) }}">
            @csrf
            @method('PUT')

            <div class="row g-2 mb-3">
                <div class="col-12 col-sm-6">
                    <label class="form-label fw-semibold text-heading">{{ __('Amount') }} <span class="text-danger">*</span></label>
                    <input type="number" step="0.01" min="0.01" name="amount" class="form-control" value="{{ (float) $payment->amount }}" dir="ltr" required>
                </div>
                <div class="col-12 col-sm-6">
                    <label class="form-label fw-semibold text-heading">{{ __('Payment Date') }} <span class="text-danger">*</span></label>
                    <input type="date" name="payment_date" class="form-control js-flatpickr-date" value="{{ $payment->payment_date ? $payment->payment_date->format('Y-m-d') : '' }}" required>
                </div>
            </div>

            <div class="row g-2 mb-3">
                <div class="col-12 col-sm-6">
                    <label class="form-label fw-semibold text-heading">{{ __('Payment Method') }} <span class="text-danger">*</span></label>
                    <select name="payment_method" class="form-select select2" data-allow-clear="false">
                        @foreach (['Cash', 'KNET', 'Bank Transfer', 'Pending', 'Imported'] as $m)
                            <option value="{{ $m }}" @selected($payment->payment_method === $m)>{{ __($m) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-sm-6">
                    <label class="form-label fw-semibold text-heading">{{ __('Payment Status') }} <span class="text-danger">*</span></label>
                    <select name="payment_status" class="form-select select2" data-allow-clear="false">
                        <option value="PAID" @selected($isPaid)>{{ __('Paid') }}</option>
                        <option value="UNPAID" @selected(!$isPaid)>{{ __('Unpaid') }}</option>
                    </select>
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label fw-semibold text-heading">{{ __('Invoice Key') }}</label>
                <input type="text" name="invoice_key" class="form-control font-monospace" value="{{ $payment->invoice_key }}" dir="ltr">
            </div>

            <div class="row g-2 mb-3">
                <div class="col-12 col-sm-6">
                    <label class="form-label fw-semibold text-heading">{{ __('Payment ID') }}</label>
                    <input type="text" name="payment_id" class="form-control font-monospace" value="{{ $payment->payment_id }}" dir="ltr">
                </div>
                <div class="col-12 col-sm-6">
                    <label class="form-label fw-semibold text-heading">{{ __('Transaction ID') }}</label>
                    <input type="text" name="transaction_id" class="form-control font-monospace" value="{{ $payment->transaction_id }}" dir="ltr">
                </div>
            </div>

            <div class="row g-2 mb-4">
                <div class="col-12 col-sm-6">
                    <label class="form-label fw-semibold text-heading">{{ __('Reference ID') }}</label>
                    <input type="text" name="ref_id" class="form-control font-monospace" value="{{ $payment->ref_id }}" dir="ltr">
                </div>
                <div class="col-12 col-sm-6">
                    <label class="form-label fw-semibold text-heading">{{ __('Track ID') }}</label>
                    <input type="text" name="track_id" class="form-control font-monospace" value="{{ $payment->track_id }}" dir="ltr">
                </div>
            </div>

            <div class="d-flex justify-content-end gap-2 pt-2 border-top">
                <button type="button" class="btn btn-label-secondary" data-bs-dismiss="offcanvas">{{ __('Cancel') }}</button>
                <button type="submit" id="btnSubmitReceiptEdit" class="btn btn-primary">
                    <i class="icon-base bx bx-save me-1"></i>{{ __('Save Changes') }}
                </button>
            </div>
        </form>
    </div>
</div>
@endif
@endsection

@section('page-script')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const $ = window.jQuery || window.$;
    const offcanvasEl = document.getElementById('editReceiptOffcanvas');
    if (!offcanvasEl) return;

    const offcanvas = bootstrap.Offcanvas.getOrCreateInstance(offcanvasEl);

    $('#btnEditReceipt').on('click', () => offcanvas.show());

    $('#editReceiptForm').on('submit', function (e) {
        e.preventDefault();
        const btn = $('#btnSubmitReceiptEdit').prop('disabled', true);
        $.ajax({
            url: $(this).attr('action'),
            type: 'POST',
            data: $(this).serialize(),
            success: function (res) {
                offcanvas.hide();
                Swal.fire({ icon: 'success', title: "{{ __('Success') }}", text: res.message, timer: 1400, showConfirmButton: false });
                setTimeout(() => window.location.reload(), 1200);
            },
            error: function (xhr) {
                Swal.fire({ icon: 'error', title: "{{ __('Error') }}", text: xhr.responseJSON?.message || "{{ __('Failed to save record.') }}" });
                btn.prop('disabled', false);
            }
        });
    });
});
</script>
@endsection
