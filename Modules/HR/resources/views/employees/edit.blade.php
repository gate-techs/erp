@extends('layouts/contentNavbarLayout')

@php
    $displayName = $employee->translate('ar')?->name ?? $employee->translate('en')?->name ?? '';
@endphp

@section('title', __('Edit Employee') . ' - ' . $displayName . ' - ' . config('variables.templateName'))

    @section('vendor-style')
        @vite([
            'resources/assets/vendor/libs/select2/select2.scss'
        ])
    @endsection

    @section('vendor-script')
        @vite([
            'resources/assets/vendor/libs/select2/select2.js'
        ])
    @endsection

    @section('content')
        <!-- Page Header with Breadcrumbs & Back Action -->
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4 employee-page-header">
            <div class="d-flex flex-column justify-content-center">
                <!-- Breadcrumb -->
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb mb-1">
                        <li class="breadcrumb-item">
                            <a href="{{ route('hr.employees.index') }}" class="text-muted fw-medium small">{{ __('Employees') }}</a>
                        </li>
                        <li class="breadcrumb-item active text-primary fw-medium small" aria-current="page">{{ $displayName }}</li>
                    </ol>
                </nav>

                <!-- Title & Back -->
                <div class="d-flex align-items-center gap-2 mt-1">
                    <a href="{{ route('hr.employees.index') }}" class="btn btn-icon btn-sm btn-outline-secondary rounded-circle employee-back-btn" title="{{ __('Back to Employees') }}">
                        <i class="bx bx-arrow-back font-20"></i>
                    </a>
                    <h4 class="mb-0 fw-bold text-heading">{{ __('Edit Employee') }}: <span class="text-primary">{{ $displayName }}</span></h4>
                </div>
            </div>

            <!-- Actions -->
            <div class="d-flex flex-wrap align-items-center gap-2 mt-3 mt-md-0">
                @if(!empty($employee->onboarding_token))
                    @php
                        $selfUpdateUrl = route('hr.onboarding.portal.show', $employee->onboarding_token);
                        $empName = $displayName;
                        $rawPhone = preg_replace('/[^0-9]/', '', $employee->phone ?? '');
                        // Prepare friendly WhatsApp message
                        $waMsg = "مرحباً {$empName}،\nيرجى الدخول على الرابط التالي لمراجعة وتحديث مستنداتك وبياناتك الشخصية والبنكية في النظام:\n{$selfUpdateUrl}\nشكراً لتعاونكم.";
                        $waUrl = "https://api.whatsapp.com/send?phone={$rawPhone}&text=" . urlencode($waMsg);
                    @endphp

                    <!-- WhatsApp Share Dropdown -->
                    <div class="btn-group">
                        <button type="button" class="btn btn-outline-success employee-page-btn d-flex align-items-center gap-2 px-3 shadow-none rounded-3" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bx bxl-whatsapp font-20"></i>
                            <span>{{ __('Send Update Link to Employee') }}</span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow border-0 p-2" style="min-width: 280px;">
                            <li>
                                <a class="dropdown-item d-flex align-items-center gap-2 py-2 rounded-2" href="{{ $waUrl }}" target="_blank">
                                    <i class="bx bxl-whatsapp text-success font-20"></i>
                                    <div>
                                        <div class="fw-bold">{{ __('Direct WhatsApp Message') }}</div>
                                        <small class="text-muted">{{ $employee->phone ?: __('No Phone Number') }}</small>
                                    </div>
                                </a>
                            </li>
                            <li><hr class="dropdown-divider my-1"></li>
                            <li>
                                <a class="dropdown-item d-flex align-items-center gap-2 py-2 rounded-2" href="javascript:void(0);" onclick="copySelfUpdateLink('{{ $selfUpdateUrl }}')">
                                    <i class="bx bx-copy text-primary font-18"></i>
                                    <div>
                                        <div class="fw-bold">{{ __('Copy Update Link') }}</div>
                                        <small class="text-muted">{{ __('Copy link to share manually') }}</small>
                                    </div>
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item d-flex align-items-center gap-2 py-2 rounded-2" href="{{ $selfUpdateUrl }}" target="_blank">
                                    <i class="bx bx-link-external text-info font-18"></i>
                                    <div>
                                        <div class="fw-bold">{{ __('Preview Update Page') }}</div>
                                        <small class="text-muted">{{ __('Open link as seen by employee') }}</small>
                                    </div>
                                </a>
                            </li>
                        </ul>
                    </div>
                @endif

                <a href="{{ route('hr.employees.index') }}" class="btn btn-outline-secondary employee-page-btn px-4 rounded-3">
                    {{ __('Cancel') }}
                </a>
                <button type="submit" form="employeeEditForm" class="btn btn-primary employee-page-btn d-flex align-items-center gap-2 px-4 shadow-none rounded-3">
                    <i class="bx bx-save font-18"></i>
                    <span>{{ __('Save Changes') }}</span>
                </button>
            </div>
        </div>

     

        <!-- Form Body -->
        <form action="{{ route('hr.employees.update', $employee->id) }}" method="POST" enctype="multipart/form-data"
            id="employeeEditForm">
            @csrf
            @method('PUT')

            @include('hr::employees.partials.form', ['employee' => $employee])

            <!-- Sticky / Clean Bottom Action Bar -->
            <div class="card shadow-sm border-0 mt-4 mb-5">
                <div class="card-body p-3 d-flex align-items-center justify-content-between">
                    <span class="text-muted small">
                        <i class="bx bx-info-circle me-1 text-primary"></i>
                        {{ __('Ensure all required fields marked with (*) are accurately filled.') }}
                    </span>
                    <div class="d-flex align-items-center gap-2">
                        <a href="{{ route('hr.employees.index') }}" class="btn btn-outline-secondary px-3">
                            {{ __('Cancel') }}
                        </a>
                        <button type="submit" class="btn btn-primary px-4 shadow-sm">
                            <i class="icon-base bx bx-check me-1"></i>
                            {{ __('Save Changes') }}
                        </button>
                    </div>
                </div>
            </div>
        </form>
    @endsection

    @section('page-script')
        <script>
            window.addEventListener('load', function () {
                const $ = window.jQuery || window.$;
                if (!$) return;

                // 1. Initialize Select2 with universal Sneat Bootstrap-5 theme matching Settings exactly
                function setupSelect2(container = document) {
                    const isRtl = $('html').attr('dir') === 'rtl' || $('html').attr('lang') === 'ar';
                    const noResultsText = isRtl ? 'لا توجد نتائج مطابقة' : 'No results found';
                    const searchingText = isRtl ? 'جاري البحث...' : 'Searching...';

                    const bilingualMatcher = function (params, data) {
                        if ($.trim(params.term) === '') return data;
                        if (typeof data.text === 'undefined') return null;
                        const term = params.term.toLowerCase();
                        const text = (data.text || '').toLowerCase();
                        const extra = data.element ? String($(data.element).attr('data-search') || '').toLowerCase() : '';
                        return (text.indexOf(term) > -1 || extra.indexOf(term) > -1) ? data : null;
                    };

                    if (typeof window.initSelect2 === 'function') {
                        window.initSelect2(container);
                    } else if ($.fn.select2) {
                        $(container).find('.select2, [data-control="select2"]').each(function () {
                            if (!$(this).hasClass('select2-hidden-accessible')) {
                                $(this).select2({
                                    theme: 'bootstrap-5',
                                    placeholder: $(this).data('placeholder') || '',
                                    allowClear: $(this).data('allow-clear') !== false,
                                    dir: isRtl ? 'rtl' : 'ltr',
                                    width: '100%',
                                    matcher: bilingualMatcher,
                                    dropdownParent: $(this).closest('.modal, .offcanvas').length ? $(this).closest('.modal, .offcanvas') : $(document.body),
                                    language: {
                                        noResults: () => noResultsText,
                                        searching: () => searchingText
                                    }
                                });
                            }
                        });
                    }

                    // Ensure bilingual search is always attached even if window.initSelect2 initialized it
                    if ($.fn.select2) {
                        $(container).find('select[data-bilingual-search="1"]').each(function () {
                            if ($(this).hasClass('select2-hidden-accessible')) {
                                $(this).select2('destroy');
                            }
                            $(this).select2({
                                theme: 'bootstrap-5',
                                placeholder: $(this).data('placeholder') || '',
                                allowClear: $(this).data('allow-clear') !== false,
                                dir: isRtl ? 'rtl' : 'ltr',
                                width: '100%',
                                matcher: bilingualMatcher,
                                dropdownParent: $(this).closest('.modal, .offcanvas').length ? $(this).closest('.modal, .offcanvas') : $(document.body),
                                language: {
                                    noResults: () => noResultsText,
                                    searching: () => searchingText
                                }
                            });
                        });
                    }
                }

                setupSelect2();

                // 2. Chained Dropdown: Administration -> Department
                const allDeptOptions = $('#department_select option').clone();
                $('#administration_select').on('change', function () {
                    const adminId = $(this).val();
                    const currentVal = $('#department_select').val();
                    $('#department_select').empty().append('<option value=""></option>');
                    allDeptOptions.each(function () {
                        const parentId = $(this).data('parent-id');
                        if (!adminId || parentId == adminId || !$(this).val()) {
                            $('#department_select').append($(this).clone());
                        }
                    });
                    if (currentVal && $('#department_select').find(`option[value="${currentVal}"]`).length) {
                        $('#department_select').val(currentVal);
                    }
                    $('#department_select').trigger('change');
                });

                // 3. Chained Dropdown: Governorate -> City
                const allCityOptions = $('#city_select option').clone();
                $('#governorate_select').on('change', function () {
                    const govId = $(this).val();
                    const currentCity = $('#city_select').val();
                    $('#city_select').empty().append('<option value=""></option>');
                    allCityOptions.each(function () {
                        const parentId = $(this).data('parent-id');
                        if (!govId || parentId == govId || !$(this).val()) {
                            $('#city_select').append($(this).clone());
                        }
                    });
                    if (currentCity && $('#city_select').find(`option[value="${currentCity}"]`).length) {
                        $('#city_select').val(currentCity);
                    }
                    $('#city_select').trigger('change');
                });

                // 4. Chained Dropdown: Bank -> Bank Branch
                const allBankBranchOptions = $('#bank_branch_select option').clone();
                $('#bank_select').on('change', function () {
                    const bankId = $(this).val();
                    const currentBranch = $('#bank_branch_select').val();
                    $('#bank_branch_select').empty().append('<option value=""></option>');
                    allBankBranchOptions.each(function () {
                        const parentId = $(this).data('parent-id');
                        if (!bankId || parentId == bankId || !$(this).val()) {
                            $('#bank_branch_select').append($(this).clone());
                        }
                    });
                    if (currentBranch && $('#bank_branch_select').find(`option[value="${currentBranch}"]`).length) {
                        $('#bank_branch_select').val(currentBranch);
                    }
                    $('#bank_branch_select').trigger('change');
                });

                // 5. Avatar Preview & Gender-based SVG Avatar Swap Handler
                const avatarInput = document.getElementById('avatarInput');
                const avatarPreview = document.getElementById('avatarPreview');
                const genderSelect = $('#genderSelect');
                let userHasUploadedAvatar = false;
                const hasCustomAvatar = avatarPreview ? avatarPreview.getAttribute('data-has-custom') === '1' : false;

                function updateSvgAvatarByGender() {
                    if (!avatarPreview || userHasUploadedAvatar || hasCustomAvatar) return;
                    const femaleSvg = avatarPreview.getAttribute('data-female-avatar');
                    const maleSvg = avatarPreview.getAttribute('data-male-avatar');
                    const selectedGender = String(genderSelect.val() || '').toLowerCase();

                    if (selectedGender === 'male' || selectedGender === 'ذكر') {
                        avatarPreview.src = maleSvg;
                    } else {
                        avatarPreview.src = femaleSvg;
                    }
                }

                if (avatarInput && avatarPreview) {
                    avatarInput.addEventListener('change', function (e) {
                        const file = e.target.files[0];
                        if (file) {
                            userHasUploadedAvatar = true;
                            const reader = new FileReader();
                            reader.onload = function (event) {
                                avatarPreview.src = event.target.result;
                            };
                            reader.readAsDataURL(file);
                            recalcLiveProfileCompletion();
                        }
                    });
                }

                if (genderSelect.length && avatarPreview) {
                    genderSelect.on('change', function () {
                        updateSvgAvatarByGender();
                        recalcLiveProfileCompletion();
                    });
                }

                // Dynamic Live Profile Completion Recalculator
                function recalcLiveProfileCompletion() {
                    const circle = document.getElementById('profileCompletionCircle');
                    const badge = document.getElementById('profileCompletionBadge');
                    if (!circle || !badge) return;

                    let points = 0;
                    // 1. Basic Info (25)
                    if ($('input[name="name_ar"]').val()?.trim() || $('input[name="name_en"]').val()?.trim()) points += 5;
                    if ($('input[name="civil_id"]').val()?.trim() || $('input[name="passport_number"]').val()?.trim()) points += 5;
                    if ($('input[name="date_of_birth"]').val()?.trim()) points += 5;
                    if ($('#genderSelect').val()) points += 5;
                    if ($('select[name="nationality"]').val()) points += 5;

                    // 2. Contact & Address (20)
                    if ($('input[name="phone"]').val()?.trim()) points += 10;
                    if ($('input[name="email"]').val()?.trim()) points += 5;
                    if ($('input[name="emergency_contact_phone"]').val()?.trim() || $('textarea[name="address_ar"]').val()?.trim() || $('#governorate_select').val()) points += 5;

                    // 3. Organization & Job (25)
                    if ($('#isHeadOfficeSwitch').is(':checked') || $('#primary_branch_id').val()) points += 10;
                    if ($('#department_select').val()) points += 5;
                    if ($('select[name="job_title_id"]').val()) points += 5;
                    if ($('input[name="hire_date"]').val()?.trim()) points += 5;

                    // 4. Working & Payroll (20)
                    if (parseFloat($('input[name="basic_salary"]').val() || 0) > 0) points += 10;
                    if ($('select[name="work_schedule_id"]').val() || $('select[name="shift_id"]').val()) points += 5;
                    if ($('#bank_select').val() || $('input[name="iban"]').val()?.trim() || $('input[name="account_number"]').val()?.trim()) points += 5;

                    // 5. Documents & Avatar (10)
                    if (userHasUploadedAvatar || hasCustomAvatar) points += 5;
                    if ($('.document-item').length > 0) points += 5;

                    const percent = Math.min(100, Math.max(0, points));
                    const circumference = 389.56;
                    const offset = Math.round(circumference - (circumference * (percent / 100)));

                    circle.style.strokeDashoffset = offset;

                    let color = '#ff3e1d';
                    let bgClass = 'bg-danger';
                    if (percent >= 80) {
                        color = '#71dd37';
                        bgClass = 'bg-success';
                    } else if (percent >= 50) {
                        color = '#ffab00';
                        bgClass = 'bg-warning';
                    }

                    circle.setAttribute('stroke', color);
                    badge.className = `position-absolute badge ${bgClass} rounded-pill text-white fw-bold shadow-sm`;
                    badge.textContent = `${percent}%`;
                }

                $(document).on('input change', 'input, select, textarea', function () {
                    recalcLiveProfileCompletion();
                });

                // 6. Dynamic Name Preview on Avatar Card
                const nameInput = document.querySelector('input[name="name_ar"]');
                const cardEmployeeName = document.getElementById('cardEmployeeName');

                if (nameInput && cardEmployeeName) {
                    nameInput.addEventListener('input', function () {
                        cardEmployeeName.textContent = this.value.trim() || "{{ $displayName }}";
                    });
                }

                // 7. User Account Toggle & Email Sync
                const accountSwitch = document.getElementById('createUserAccountSwitch');
                const accountFields = document.getElementById('userAccountFields');

                if (accountSwitch && accountFields) {
                    accountSwitch.addEventListener('change', function () {
                        if (this.checked) {
                            accountFields.classList.remove('d-none');
                            setupSelect2(accountFields);
                        } else {
                            accountFields.classList.add('d-none');
                        }
                    });
                }

                // Two-way sync between User Account Email and Contact Email
                $('#userAccountEmail').on('input change', function () {
                    $('#contactEmail').val($(this).val());
                });
                $('#contactEmail').on('input change', function () {
                    $('#userAccountEmail').val($(this).val());
                });

                // Academic Teacher toggle role auto-sync
                $('#isTeacherSwitch').on('change', function () {
                    const isTeacher = $(this).is(':checked');
                    const $roleSelect = $('select[name="role"]');
                    if (isTeacher) {
                        if (!$roleSelect.val() || $roleSelect.val() === 'employee') {
                            $roleSelect.val('teacher').trigger('change');
                        }
                    } else {
                        if ($roleSelect.val() === 'teacher') {
                            $roleSelect.val('employee').trigger('change');
                        }
                    }
                });

                // 8. Dynamic Salary Allowances Repeater
                let allowanceIndex = $('#allowancesTableBody tr.allowance-row').length;
                $('#btnAddAllowance').on('click', function () {
                    const templateHtml = $('#allowanceRowTemplate').html();
                    if (!templateHtml) return;

                    const renderedHtml = templateHtml.replace(/__INDEX__/g, allowanceIndex);
                    allowanceIndex++;

                    const $newRow = $(renderedHtml);
                    $('#allowancesTableBody').append($newRow);
                    $('#noAllowancesAlert').addClass('d-none');

                    setupSelect2($newRow);
                });

                $(document).on('click', '.btn-remove-allowance', function () {
                    $(this).closest('tr.allowance-row').remove();
                    if ($('#allowancesTableBody tr.allowance-row').length === 0) {
                        $('#noAllowancesAlert').removeClass('d-none');
                    }
                });

                // Employee File Upload custom handler
                $(document).on('change', '.employee-file-input', function() {
                    let fileName = $(this).val().split('\\').pop() || "{{ __('No file chosen') }}";
                    $(this).closest('.employee-file-upload').find('.employee-file-name').text(fileName);
                });
// 9. Dynamic Documents Repeater
                let documentIndex = $('#documentsContainer .document-item').length;
                $('#btnAddDocument').on('click', function () {
                    const templateHtml = $('#documentItemTemplate').html();
                    if (!templateHtml) return;

                    const docNum = $('#documentsContainer .document-item').length + 1;
                    let renderedHtml = templateHtml.replace(/__INDEX__/g, documentIndex);
                    renderedHtml = renderedHtml.replace(/__DOC_NUM__/g, docNum);
                    documentIndex++;

                    const $newDoc = $(renderedHtml);
                    $('#documentsContainer').append($newDoc);
                    $('#noDocumentsAlert').addClass('d-none');

                    setupSelect2($newDoc);
                });

                $(document).on('click', '.btn-remove-document', function () {
                    $(this).closest('.document-item').remove();
                    $('#documentsContainer .document-item').each(function (idx) {
                        $(this).find('.doc-number-label').text(idx + 1);
                    });
                    if ($('#documentsContainer .document-item').length === 0) {
                        $('#noDocumentsAlert').removeClass('d-none');
                    }
                });
            });

            function copySelfUpdateLink(url) {
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(url).then(function() {
                        alert("{{ __('تم نسخ رابط تعديل البيانات بنجاح!') }}");
                    }).catch(function() {
                        fallbackCopyText(url);
                    });
                } else {
                    fallbackCopyText(url);
                }
            }

            function fallbackCopyText(text) {
                const tempInput = document.createElement("input");
                tempInput.value = text;
                document.body.appendChild(tempInput);
                tempInput.select();
                document.execCommand("copy");
                document.body.removeChild(tempInput);
                alert("{{ __('تم نسخ رابط تعديل البيانات بنجاح!') }}");
            }
        </script>
    @endsection