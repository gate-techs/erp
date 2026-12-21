@extends('layouts/contentNavbarLayout')

@php
    $isEdit = $requestModel->exists;
    $pageTitle = $isEdit ? __('Edit Withdrawal Request') : __('Add Withdrawal Request');
    $formAction = $isEdit
        ? route('academic.withdrawal-requests.update', $requestModel->id)
        : route('academic.withdrawal-requests.store');
@endphp

@section('title', $pageTitle . ' - ' . config('variables.templateName'))

@section('page-style')
<style>
    .withdrawal-sheet-card {
        border: 1.5px solid #f7b7cf;
        border-radius: 14px;
        background: #fff;
        box-shadow: 0 4px 18px rgba(236, 72, 134, 0.06);
    }
    .withdrawal-pill-banner {
        display: inline-block;
        background: linear-gradient(135deg, #f04884 0%, #ef5a92 100%);
        color: #fff;
        border-radius: 50px;
        padding: 10px 44px;
        box-shadow: 0 8px 20px rgba(240, 72, 132, 0.28);
        text-align: center;
    }
    .withdrawal-pill-banner .title-ar {
        font-size: 1.25rem;
        font-weight: 700;
        line-height: 1.3;
    }
    .withdrawal-pill-banner .title-en {
        font-size: 0.9rem;
        font-weight: 600;
        opacity: 0.95;
    }
    .withdrawal-section-box {
        border: 1px solid #e6e8ec;
        border-radius: 10px;
        padding: 16px;
        background: #fff;
    }
    .withdrawal-section-title {
        color: #164b67;
        font-weight: 700;
        font-size: 0.98rem;
        text-align: center;
        margin-bottom: 12px;
    }
    .signature-pad-wrapper {
        position: relative;
        border: 1.5px dashed #d4d8df;
        border-radius: 10px;
        background: #fcfcfd;
        height: 165px;
        overflow: hidden;
    }
    .signature-pad-canvas {
        width: 100%;
        height: 100%;
        display: block;
        cursor: crosshair;
        touch-action: none;
    }
    .signature-clear-btn {
        position: absolute;
        top: 8px;
        inset-inline-end: 8px;
        z-index: 5;
    }
    .non-refundable-note {
        color: #e63975;
        font-weight: 600;
        font-size: 0.88rem;
        text-align: center;
    }
</style>
@endsection

@section('content')
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1 d-flex align-items-center gap-2">
            <i class="icon-base bx bx-log-out-circle text-primary font-24"></i>
            <span>{{ $pageTitle }}</span>
        </h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 small">
                <li class="breadcrumb-item"><a href="{{ url('/') }}">{{ __('Dashboard') }}</a></li>
                <li class="breadcrumb-item"><a href="{{ route('academic.withdrawal-requests.index') }}">{{ __('Student Withdrawal Requests') }}</a></li>
                <li class="breadcrumb-item active">{{ $pageTitle }}</li>
            </ol>
        </nav>
    </div>

    <div class="d-flex gap-2">
        @if ($isEdit)
            <a href="{{ route('academic.withdrawal-requests.pdf', $requestModel->id) }}" target="_blank" class="btn btn-outline-danger d-flex align-items-center gap-1">
                <i class="icon-base bx bxs-file-pdf font-18"></i>
                <span>{{ __('Print PDF') }}</span>
            </a>
        @endif
        <a href="{{ route('academic.withdrawal-requests.index') }}" class="btn btn-label-secondary d-flex align-items-center gap-1">
            <i class="icon-base bx bx-arrow-back font-18"></i>
            <span>{{ __('Back') }}</span>
        </a>
    </div>
</div>

@if ($errors->any())
    <div class="alert alert-danger mb-4">
        <ul class="mb-0">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<form id="withdrawalForm" action="{{ $formAction }}" method="POST">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif

    <input type="hidden" name="parent_signature_data" id="parent_signature_data">
    <input type="hidden" name="manager_signature_data" id="manager_signature_data">
    <input type="hidden" name="clear_parent_signature" id="clear_parent_signature" value="0">
    <input type="hidden" name="clear_manager_signature" id="clear_manager_signature" value="0">

    <!-- CARD 1: Student Withdrawal Request -->
    <div class="withdrawal-sheet-card p-4 mb-4">
        <!-- Brand Header -->
        <div class="text-center mb-4">
            <div class="mb-3">
                <img src="{{ asset('assets/img/illustrations/astro-logo.png') }}" alt="Astro Leaders Academy" style="max-height: 62px;">
            </div>
            <div class="withdrawal-pill-banner">
                <div class="title-ar">طلب إنسحاب الطالب</div>
                <div class="title-en">Student Withdrawal Request</div>
            </div>
        </div>

        <!-- Core Fields -->
        <div class="row g-3 mb-3">
            <div class="col-12 col-md-6">
                <label class="form-label fw-semibold text-heading" for="nursery_id">{{ __('Nursery') }} <span class="text-danger">*</span></label>
                <select name="nursery_id" id="nursery_id" class="select2 form-select" required>
                    <option value="">{{ __('Select Nursery') }}</option>
                    @foreach ($nurseries as $nursery)
                        <option value="{{ $nursery->id }}" @selected(old('nursery_id', $requestModel->nursery_id ?? ($nurseries->count() === 1 ? $nurseries->first()->id : '')) == $nursery->id)>
                            {{ $nursery->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="col-12 col-md-6">
                <label class="form-label fw-semibold text-heading" for="parent_id">{{ __('Parent Name') }} <span class="text-danger">*</span></label>
                <select name="parent_id" id="parent_id" class="select2 form-select" required>
                    <option value="">{{ __('Select Parent') }}</option>
                    @foreach ($parents as $parent)
                        <option value="{{ $parent->id }}"
                            data-country-code="{{ $parent->country_code ?? '+965' }}"
                            data-mobile="{{ $parent->mobile ?? $parent->phone ?? '' }}"
                            @selected(old('parent_id', $requestModel->parent_id) == $parent->id)>
                            {{ $parent->name }} {{ $parent->mobile ? '(' . $parent->mobile . ')' : '' }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="col-12 col-md-6">
                <label class="form-label fw-semibold text-heading" for="student_id">{{ __('Student Name') }} <span class="text-danger">*</span></label>
                <select name="student_id" id="student_id" class="select2 form-select" required>
                    <option value="">{{ __('Select Student') }}</option>
                    @foreach ($students as $student)
                        <option value="{{ $student->id }}"
                            data-nursery-id="{{ $student->nursery_id }}"
                            data-branch-id="{{ $student->branch_id }}"
                            data-classroom-id="{{ $student->classroom_id }}"
                            data-civil-id="{{ $student->civil_id }}"
                            @selected(old('student_id', $requestModel->student_id) == $student->id)>
                            {{ $student->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="col-12 col-md-6">
                <label class="form-label fw-semibold text-heading" for="date">{{ __('Date') }}</label>
                <input type="date" name="date" id="date" class="form-control js-flatpickr-date" value="{{ old('date', $requestModel->date ? $requestModel->date->format('Y-m-d') : now()->toDateString()) }}">
            </div>

            <div class="col-12 col-md-4">
                <label class="form-label fw-semibold text-heading" for="branch_id">{{ __('Branch') }} <span class="text-danger">*</span></label>
                <select name="branch_id" id="branch_id" class="select2 form-select" required>
                    <option value="">{{ __('Select Branch') }}</option>
                    @foreach ($branches as $branch)
                        <option value="{{ $branch->id }}" @selected(old('branch_id', $requestModel->branch_id) == $branch->id)>
                            {{ $branch->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="col-12 col-md-4">
                <label class="form-label fw-semibold text-heading" for="classroom_id">{{ __('Classroom') }} <span class="text-danger">*</span></label>
                <select name="classroom_id" id="classroom_id" class="select2 form-select" required>
                    <option value="">{{ __('Select Classroom') }}</option>
                    @foreach ($classrooms as $classroom)
                        <option value="{{ $classroom->id }}" @selected(old('classroom_id', $requestModel->classroom_id) == $classroom->id)>
                            {{ $classroom->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="col-12 col-md-4">
                <label class="form-label fw-semibold text-heading" for="civil_id">{{ __('Civil ID') }} <span class="text-danger">*</span></label>
                <input type="text" name="civil_id" id="civil_id" class="form-control font-monospace" value="{{ old('civil_id', $requestModel->civil_id) }}" required>
            </div>

            <div class="col-12 col-md-3">
                <label class="form-label fw-semibold text-heading" for="country_code">{{ __('Country Code') }}</label>
                <input type="text" name="country_code" id="country_code" class="form-control" value="{{ old('country_code', $requestModel->country_code ?? '+965') }}">
            </div>

            <div class="col-12 col-md-5">
                <label class="form-label fw-semibold text-heading" for="mobile">{{ __('Mobile') }}</label>
                <input type="text" name="mobile" id="mobile" class="form-control" value="{{ old('mobile', $requestModel->mobile) }}">
            </div>
        </div>

        <!-- Reason for Cancellation -->
        <div class="withdrawal-section-box mb-4">
            <div class="withdrawal-section-title">سبب الإلغاء • Reason for cancellation</div>
            <textarea name="reason_for_cancellation" id="reason_for_cancellation" rows="4" class="form-control" placeholder="{{ __('Write reason for withdrawal...') }}">{{ old('reason_for_cancellation', $requestModel->reason_for_cancellation) }}</textarea>
        </div>

        <!-- Signatures -->
        <div class="border-top border-dashed pt-4 mb-3">
            <div class="withdrawal-section-title mb-3">التوقيعات • Signatures</div>
            <div class="row g-3">
                <!-- Parent Signature -->
                <div class="col-12 col-md-6">
                    <label class="form-label fw-semibold text-heading d-block mb-2">توقيع ولي الأمر / Parent's Signature</label>
                    <div class="signature-pad-wrapper" id="parentSigWrapper">
                        <button type="button" class="btn btn-xs btn-label-danger signature-clear-btn" data-target="parent">
                            <i class="icon-base bx bx-eraser me-1"></i>{{ __('Clear') }}
                        </button>
                        <canvas id="parentSignatureCanvas" class="signature-pad-canvas"></canvas>
                    </div>
                    @if ($requestModel->parent_signature_url)
                        <div class="mt-2 small text-muted" id="existingParentSigPreview">
                            <span>{{ __('Current saved signature:') }}</span>
                            <img src="{{ $requestModel->parent_signature_url }}" alt="Parent Signature" class="ms-2 border rounded bg-white p-1" style="max-height: 48px;">
                        </div>
                    @endif
                </div>

                <!-- Manager Signature -->
                <div class="col-12 col-md-6">
                    <label class="form-label fw-semibold text-heading d-block mb-2">توقيع مدير الفرع / Branch Manager Signature</label>
                    <div class="signature-pad-wrapper" id="managerSigWrapper">
                        <button type="button" class="btn btn-xs btn-label-danger signature-clear-btn" data-target="manager">
                            <i class="icon-base bx bx-eraser me-1"></i>{{ __('Clear') }}
                        </button>
                        <canvas id="managerSignatureCanvas" class="signature-pad-canvas"></canvas>
                    </div>
                    @if ($requestModel->manager_signature_url)
                        <div class="mt-2 small text-muted" id="existingManagerSigPreview">
                            <span>{{ __('Current saved signature:') }}</span>
                            <img src="{{ $requestModel->manager_signature_url }}" alt="Manager Signature" class="ms-2 border rounded bg-white p-1" style="max-height: 48px;">
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="non-refundable-note mt-3">
            ملاحظة: رسوم التسجيل غير مستردة • Note: Registration Fee is Not Refundable
        </div>
    </div>

    <!-- CARD 2: Financial Dues -->
    <div class="withdrawal-sheet-card p-4 mb-4">
        <div class="text-center mb-4">
            <div class="mb-3">
                <img src="{{ asset('assets/img/illustrations/astro-logo.png') }}" alt="Astro Leaders Academy" style="max-height: 54px;">
            </div>
            <div class="withdrawal-pill-banner">
                <div class="title-ar">المستحقات المالية</div>
                <div class="title-en">Financial dues</div>
            </div>
        </div>

        <div class="withdrawal-section-box mb-3">
            <div class="withdrawal-section-title">مطالبات ولي الأمر المالية • Parental Financial Obligations</div>
            <textarea name="parental_financial_obligations" id="parental_financial_obligations" rows="4" class="form-control">{{ old('parental_financial_obligations', $requestModel->parental_financial_obligations) }}</textarea>
        </div>

        <div class="withdrawal-section-box mb-3">
            <div class="withdrawal-section-title">تقرير إدارة الفرع • Management Report</div>
            <textarea name="management_report" id="management_report" rows="4" class="form-control">{{ old('management_report', $requestModel->management_report) }}</textarea>
        </div>

        <div class="non-refundable-note mt-3">
            ملاحظة: رسوم التسجيل غير مستردة • Note: Registration Fee is Not Refundable
        </div>
    </div>

    <!-- Submit Bar -->
    <div class="d-flex justify-content-end gap-2 mb-4">
        <a href="{{ route('academic.withdrawal-requests.index') }}" class="btn btn-label-secondary px-4">{{ __('Cancel') }}</a>
        <button type="submit" class="btn btn-primary px-5 d-flex align-items-center gap-2 shadow-sm">
            <i class="icon-base bx bx-save font-18"></i>
            <span>{{ __('Save Withdrawal Request') }}</span>
        </button>
    </div>
</form>
@endsection

@section('page-script')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const $ = window.jQuery || window.$;
    const studentsByParentUrl = "{{ route('academic.withdrawal-requests.students-by-parent') }}";

    if (typeof window.initSelect2 === 'function') {
        window.initSelect2(document);
    }

    // Load students when parent changes
    $('#parent_id').on('change', function () {
        const parentId = $(this).val();
        const nurseryId = $('#nursery_id').val();
        const selectedOption = $(this).find('option:selected');
        const cCode = selectedOption.data('country-code');
        const mobile = selectedOption.data('mobile');

        if (cCode) $('#country_code').val(cCode);
        if (mobile) $('#mobile').val(mobile);

        const studentSelect = $('#student_id');
        studentSelect.empty().append(`<option value="">{{ __('Select Student') }}</option>`);

        if (!parentId) {
            studentSelect.trigger('change.select2');
            return;
        }

        $.get(studentsByParentUrl, { parent_id: parentId, nursery_id: nurseryId }, function (res) {
            const list = res.students || [];
            list.forEach(s => {
                const opt = new Option(s.name, s.id, false, false);
                $(opt).attr({
                    'data-nursery-id': s.nursery_id || '',
                    'data-branch-id': s.branch_id || '',
                    'data-classroom-id': s.classroom_id || '',
                    'data-civil-id': s.civil_id || ''
                });
                studentSelect.append(opt);
            });
            studentSelect.trigger('change.select2');
        });
    });

    // Auto-fill branch, classroom, civil_id when student is selected
    $('#student_id').on('change', function () {
        const opt = $(this).find('option:selected');
        const nurseryId   = opt.attr('data-nursery-id');
        const branchId    = opt.attr('data-branch-id');
        const classroomId = opt.attr('data-classroom-id');
        const civilId     = opt.attr('data-civil-id');

        if (nurseryId) $('#nursery_id').val(nurseryId).trigger('change.select2');
        if (branchId) $('#branch_id').val(branchId).trigger('change.select2');
        if (classroomId) $('#classroom_id').val(classroomId).trigger('change.select2');
        if (civilId) $('#civil_id').val(civilId);
    });

    // Lightweight HTML5 Signature Pad (Mouse + Touch)
    function initSignaturePad(canvasId) {
        const canvas = document.getElementById(canvasId);
        const ctx = canvas.getContext('2d');
        let drawing = false;
        let hasStrokes = false;

        function resizeCanvas() {
            const ratio = Math.max(window.devicePixelRatio || 1, 1);
            const rect = canvas.getBoundingClientRect();
            if (rect.width === 0 || rect.height === 0) return;
            canvas.width = rect.width * ratio;
            canvas.height = rect.height * ratio;
            ctx.scale(ratio, ratio);
            ctx.lineWidth = 2.2;
            ctx.lineCap = 'round';
            ctx.lineJoin = 'round';
            ctx.strokeStyle = '#1e293b';
        }

        resizeCanvas();

        function getPos(e) {
            const rect = canvas.getBoundingClientRect();
            const clientX = e.touches ? e.touches[0].clientX : e.clientX;
            const clientY = e.touches ? e.touches[0].clientY : e.clientY;
            return { x: clientX - rect.left, y: clientY - rect.top };
        }

        function start(e) {
            e.preventDefault();
            drawing = true;
            hasStrokes = true;
            const pos = getPos(e);
            ctx.beginPath();
            ctx.moveTo(pos.x, pos.y);
        }

        function move(e) {
            if (!drawing) return;
            e.preventDefault();
            const pos = getPos(e);
            ctx.lineTo(pos.x, pos.y);
            ctx.stroke();
        }

        function end() {
            drawing = false;
        }

        canvas.addEventListener('mousedown', start);
        canvas.addEventListener('mousemove', move);
        window.addEventListener('mouseup', end);

        canvas.addEventListener('touchstart', start, { passive: false });
        canvas.addEventListener('touchmove', move, { passive: false });
        canvas.addEventListener('touchend', end);

        return {
            clear() {
                ctx.clearRect(0, 0, canvas.width, canvas.height);
                hasStrokes = false;
            },
            isDirty() {
                return hasStrokes;
            },
            toDataURL() {
                return canvas.toDataURL('image/png');
            }
        };
    }

    const parentPad = initSignaturePad('parentSignatureCanvas');
    const managerPad = initSignaturePad('managerSignatureCanvas');

    $('.signature-clear-btn').on('click', function () {
        const target = $(this).data('target');
        if (target === 'parent') {
            parentPad.clear();
            $('#clear_parent_signature').val('1');
            $('#existingParentSigPreview').hide();
        } else {
            managerPad.clear();
            $('#clear_manager_signature').val('1');
            $('#existingManagerSigPreview').hide();
        }
    });

    $('#withdrawalForm').on('submit', function () {
        if (parentPad.isDirty()) {
            $('#parent_signature_data').val(parentPad.toDataURL());
            $('#clear_parent_signature').val('0');
        }
        if (managerPad.isDirty()) {
            $('#manager_signature_data').val(managerPad.toDataURL());
            $('#clear_manager_signature').val('0');
        }
    });
});
</script>
@endsection
