{{-- Details of a request, and its approval by finance. Filled from the row that opens it. --}}
@php
    $amounts = ['net' => __('Due after the withdrawal'), 'paid' => __('Amount paid'), 'remaining' => __('Remaining'), 'balance' => __('Student balance in the books')];
    $facts = ['student_code' => __('Student code'), 'civil_id' => __('Civil ID'), 'branch' => __('Branch'), 'stage' => __('Stage'),
        'guardian' => __('Guardian'), 'request_date' => __('Request date'), 'withdrawal_date' => __('Withdrawal date'), 'status_name' => __('Request status')];
    $texts = ['reason' => __('Reason for Withdrawal'), 'parental_financial_obligations' => __('Parental Financial Obligations'),
        'management_report' => __('Management Report'), 'finance_note' => __('Finance note'), 'rejection_reason' => __('Rejection Reason')];
@endphp
<div class="modal fade" id="reviewModal" tabindex="-1" aria-labelledby="reviewTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="reviewTitle" data-field="student"></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2 mb-3">
                    @foreach($amounts as $field => $label)
                        <div class="col-6 col-md-3"><div class="border rounded p-2 h-100">
                            <div class="text-muted small">{{ $label }}</div>
                            <div class="fw-bold fs-5 wd-amount" dir="ltr" data-field="{{ $field }}"></div>
                        </div></div>
                    @endforeach
                </div>
                <dl class="row g-2 mb-3">
                    @foreach($facts as $field => $label)
                        <div class="col-6 col-md-3"><dt class="text-muted small fw-normal">{{ $label }}</dt><dd class="mb-0 fw-semibold" data-field="{{ $field }}"></dd></div>
                    @endforeach
                    <div class="col-6 col-md-3" data-if="reviewed_by"><dt class="text-muted small fw-normal">{{ __('Reviewed by') }}</dt><dd class="mb-0 fw-semibold"><span data-field="reviewed_by"></span> <small class="text-muted" data-if="reviewed_at" data-field="reviewed_at" dir="ltr"></small></dd></div>
                </dl>
                @foreach($texts as $field => $label)
                    <div class="mb-2" data-if="{{ $field }}"><div class="text-muted small">{{ $label }}</div><div class="wd-text" data-field="{{ $field }}"></div></div>
                @endforeach

                @can('accounting.reports.students-withdrawn.review')
                    <div data-if="is_open" class="border-top pt-3 mt-3">
                        <form method="POST" data-action="{{ route('accounting.reports.students-withdrawn.approve', '__ID__') }}">
                            @csrf
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label" for="review_date">{{ __('Withdrawal date') }} *</label>
                                    <input type="text" id="review_date" name="withdrawal_date" class="form-control js-flatpickr-date" autocomplete="off" required>
                                </div>
                                <div class="col-md-8">
                                    <label class="form-label" for="review_note">{{ __('Finance note') }}</label>
                                    <input type="text" id="review_note" name="note" class="form-control" maxlength="2000">
                                </div>
                            </div>
                            <p class="text-muted small my-3">{{ __('The student becomes withdrawn on this date. No journal entry is made: post any refund or cancelled fees yourself.') }}</p>
                            <div class="d-flex flex-wrap gap-2">
                                <button type="submit" class="btn btn-success">{{ __('Approve the withdrawal') }}</button>
                                <button type="button" class="btn btn-label-danger" data-bs-toggle="collapse" data-bs-target="#rejectForm" aria-expanded="false" aria-controls="rejectForm">{{ __('Reject') }}</button>
                            </div>
                        </form>
                        <form method="POST" class="collapse mt-3" id="rejectForm" data-action="{{ route('accounting.reports.students-withdrawn.reject', '__ID__') }}">
                            @csrf
                            <label class="form-label" for="reject_reason">{{ __('Rejection Reason') }} *</label>
                            <textarea id="reject_reason" name="reason" class="form-control mb-2" rows="2" maxlength="2000" required></textarea>
                            <button type="submit" class="btn btn-danger">{{ __('Confirm the rejection') }}</button>
                        </form>
                    </div>
                @endcan
            </div>
        </div>
    </div>
</div>
