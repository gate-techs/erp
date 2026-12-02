@extends('employeeportal::layouts.master')

@section('title', __('Requests'))

@section('content')
<div class="requests-page-container">
    <!-- Top Navigation Header -->
    <div class="requests-nav-header">
        <a href="{{ route('portal.dashboard', [], false) }}" class="requests-back-btn" title="{{ __('Back') }}">
            <i class="bx {{ app()->getLocale() === 'ar' ? 'bx-right-arrow-alt' : 'bx-left-arrow-alt' }}"></i>
        </a>
        <h1 class="requests-header-title">{{ __('Requests') }}</h1>
        @include('employeeportal::components.notification-bell')
    </div>

    <div class="requests-banner-card">
        <h2 class="requests-banner-title">{{ __('Submit New Request') }}</h2>
        <p class="requests-banner-desc">
            {{ __('Choose transaction type for documentation and approval by Academic Management & HR.') }}
        </p>
    </div>

    <!-- 2. Grid Cards (2x2 matching exact image) -->
    <div class="requests-grid">
        <!-- 1. طلب إجازة (Leave Request) -->
        <a href="{{ route('portal.leaves.create') }}" class="request-item-card request-card-orange">
            <div>
                <div class="request-card-icon-box icon-box-orange">
                    <i class="bx bx-calendar-event"></i>
                </div>
                <h3 class="request-card-title">{{ __('Leave Request') }}</h3>
                <p class="request-card-desc">
                    {{ __('Annual, sick, or emergency leave for educators') }}
                </p>
            </div>
            <div class="request-card-footer">
                <span class="request-tag-text">{{ __('Direct to Admin') }}</span>
                <i class="bx {{ app()->getLocale() === 'ar' ? 'bx-left-arrow-alt' : 'bx-right-arrow-alt' }} request-arrow-icon"></i>
            </div>
        </a>

        <!-- 2. استئذان ومغادرة (Permission / Early Leave) -->
        <a href="{{ route('portal.permissions.create') }}" class="request-item-card request-card-navy">
            <div>
                <div class="request-card-icon-box icon-box-blue">
                    <i class="bx bx-time-five"></i>
                </div>
                <h3 class="request-card-title">{{ __('Permission Request') }}</h3>
                <p class="request-card-desc">
                    {{ __('Temporary exit or early departure permit during classes') }}
                </p>
            </div>
            <div class="request-card-footer">
                <span class="request-tag-text">{{ __('Instant Approval') }}</span>
                <i class="bx {{ app()->getLocale() === 'ar' ? 'bx-left-arrow-alt' : 'bx-right-arrow-alt' }} request-arrow-icon"></i>
            </div>
        </a>

        <!-- 3. تحديث مستند (Document Update) -->
        <a href="{{ route('portal.documents.index') }}" class="request-item-card request-card-navy">
            <div>
                <div class="request-card-icon-box icon-box-navy">
                    <i class="bx bx-file"></i>
                </div>
                <h3 class="request-card-title">{{ __('Document Update') }}</h3>
                <p class="request-card-desc">
                    {{ __('Civil ID, driving license, or certificate renewals') }}
                </p>
            </div>
            <div class="request-card-footer">
                <span class="request-tag-text">{{ __('Human Resources') }}</span>
                <i class="bx {{ app()->getLocale() === 'ar' ? 'bx-left-arrow-alt' : 'bx-right-arrow-alt' }} request-arrow-icon"></i>
            </div>
        </a>

        <!-- 4. سلفة مالية (Financial Loan) -->
        <a href="{{ route('portal.loans.create') }}" class="request-item-card request-card-orange">
            <div>
                <div class="request-card-icon-box icon-box-gold">
                    <i class="bx bx-wallet"></i>
                </div>
                <h3 class="request-card-title">{{ __('Financial Advance') }}</h3>
                <p class="request-card-desc">
                    {{ __('Request salary advance or salary entitlement installments') }}
                </p>
            </div>
            <div class="request-card-footer">
                <span class="request-tag-text">{{ __('Accounting Dept') }}</span>
                <i class="bx {{ app()->getLocale() === 'ar' ? 'bx-left-arrow-alt' : 'bx-right-arrow-alt' }} request-arrow-icon"></i>
            </div>
        </a>

        <!-- 5. إخلاء طرف ونهاية خدمة (Exit Clearance) -->
        <a href="{{ route('portal.clearances.create') }}" class="request-item-card request-card-orange" style="grid-column: 1 / -1;">
            <div class="d-flex align-items-start gap-3">
                <div class="request-card-icon-box" style="background: #FEF2F2; color: #DC2626; border: 1px solid #FEE2E2; margin-bottom: 0;">
                    <i class="bx bx-user-x"></i>
                </div>
                <div class="flex-grow-1">
                    <h3 class="request-card-title text-danger">{{ __('Exit Clearance & End of Service') }}</h3>
                    <p class="request-card-desc mb-0">
                        {{ __('Submit resignation, hand over company assets, and track end-of-service departmental clearances') }}
                    </p>
                </div>
            </div>
            <div class="request-card-footer mt-3">
                <span class="request-tag-text text-danger">{{ __('HR & Department Handover') }}</span>
                <div class="d-flex align-items-center gap-2">
                    <span class="small text-muted">{{ __('Track Journey') }}</span>
                    <i class="bx {{ app()->getLocale() === 'ar' ? 'bx-left-arrow-alt' : 'bx-right-arrow-alt' }} request-arrow-icon"></i>
                </div>
            </div>
        </a>

        <!-- 6. استرو يسمع (Astro Listens) -->
        <a href="{{ route('portal.astro-listens.index') }}" class="request-item-card" style="grid-column: 1 / -1;">
            <div class="d-flex align-items-start gap-3">
                <div class="request-card-icon-box" style="background: #EEF2FF; color: #4F46E5; border: 1px solid #E0E7FF; margin-bottom: 0;">
                    <i class="bx bx-message-rounded-dots"></i>
                </div>
                <div class="flex-grow-1">
                    <h3 class="request-card-title text-primary">{{ __('Astro Listens') }}</h3>
                    <p class="request-card-desc mb-0">
                        {{ __('Send a Message or Complaint') }}
                    </p>
                </div>
            </div>
            <div class="request-card-footer mt-3">
                <span class="request-tag-text text-primary">{{ __('Astro Listens') }}</span>
                <div class="d-flex align-items-center gap-2">
                    <span class="small text-muted">{{ __('Send Message') }}</span>
                    <i class="bx {{ app()->getLocale() === 'ar' ? 'bx-left-arrow-alt' : 'bx-right-arrow-alt' }} request-arrow-icon"></i>
                </div>
            </div>
        </a>
    </div>
</div>
@endsection
