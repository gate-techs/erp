<!-- Modal: Employees who did not check in -->
<div class="modal fade" id="modalMissingAttendance" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content shadow-lg border-0">
            <div class="modal-header border-bottom py-3 px-4">
                <h5 class="modal-title fw-bold text-heading d-flex align-items-center gap-2">
                    <i class="bx bx-user-x text-danger"></i>
                    <span>{{ __('Employees Who Did Not Check In') }}</span>
                    <span class="badge bg-label-danger" id="missingCount">0</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
            </div>
            <div class="modal-body px-4">
                <div class="mb-3" style="max-width: 220px;">
                    <label class="form-label fw-semibold" for="missingDate">{{ __('Date') }}</label>
                    <input type="date" class="form-control js-flatpickr-date" id="missingDate" value="{{ $missingDate }}">
                </div>
                <div class="alert alert-warning d-none" id="missingNoData">{{ __('No attendance has been recorded for this day yet. Make sure the attendance sheet is imported before sending.') }}</div>
                <div id="missingAlert" class="alert d-none"></div>
                <div class="table-responsive">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>{{ __('Employee') }}</th>
                                <th>{{ __('Branch') }}</th>
                                <th>{{ __('Shift') }}</th>
                            </tr>
                        </thead>
                        <tbody id="missingRows"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer border-top d-flex justify-content-between">
                <small class="text-muted" id="missingRecipients"></small>
                <button type="button" class="btn btn-primary d-flex align-items-center gap-2" id="btnNotifyMissing" disabled>
                    <i class="bx bx-bell"></i><span>{{ __('Confirm & Notify HR') }}</span>
                </button>
            </div>
        </div>
    </div>
</div>
