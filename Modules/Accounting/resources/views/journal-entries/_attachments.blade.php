@php
    $existingAttachments = $existingAttachments ?? collect();
    $entryIdForAttachments = $entryIdForAttachments ?? null;
    $showCardHeader = $showCardHeader ?? true;
    $widgetId = 'je_att_' . ($entryIdForAttachments ?: 'new');
@endphp

<style>
    .je-dropzone {
        border: 2px dashed #c9d2e3;
        border-radius: 0.75rem;
        background: #f8faff;
        padding: 1.5rem 1rem;
        text-align: center;
        cursor: pointer;
        transition: all 0.2s ease;
    }
    .je-dropzone:hover,
    .je-dropzone.is-dragover {
        border-color: var(--bs-primary);
        background: rgba(var(--bs-primary-rgb), 0.06);
    }
    .je-attachment-chip {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.75rem;
        padding: 0.55rem 0.85rem;
        border: 1px solid #e7e9f0;
        border-radius: 0.5rem;
        background: #fff;
    }
</style>

<div class="card shadow-sm border-0 mb-4 je-attachments-card" id="{{ $widgetId }}">
    @if($showCardHeader)
        <div class="card-header bg-transparent border-bottom py-3 d-flex align-items-center justify-content-between flex-wrap gap-2">
            <div class="d-flex align-items-center gap-2">
                <i class="icon-base bx bx-paperclip text-primary font-20"></i>
                <h6 class="fw-bold mb-0">{{ __('المرفقات والروابط') }}</h6>
                @if($existingAttachments->isNotEmpty())
                    <span class="badge bg-label-primary">{{ $existingAttachments->count() }}</span>
                @endif
            </div>
            <small class="text-muted">{{ __('PDF · صور · Excel · Word · أي ملف (بحد أقصى 20 ميجا للملف) أو رابط خارجي') }}</small>
        </div>
    @endif

    <div class="card-body py-3">
        <!-- Drag & Drop Multi-File Zone -->
        <div class="je-dropzone mb-3" data-dropzone="{{ $widgetId }}">
            <input type="file"
                   name="attachments[]"
                   multiple
                   class="d-none je-file-input"
                   id="{{ $widgetId }}_files">
            <i class="icon-base bx bx-cloud-upload text-primary" style="font-size: 2.2rem;"></i>
            <div class="fw-semibold text-heading mt-1">{{ __('اسحب الملفات وأفلتها هنا أو اضغط للاختيار') }}</div>
            <div class="small text-muted mt-1">{{ __('يمكنك رفع عدة ملفات معًا (PDF، صور، Excel، Word، إلخ)') }}</div>
        </div>

        <!-- Pending Selected Files List -->
        <div class="je-selected-files d-flex flex-column gap-2 mb-3"></div>

        <!-- External Links Repeater -->
        <div class="border-top pt-3 mt-2">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <span class="small fw-semibold text-heading d-flex align-items-center gap-1">
                    <i class="icon-base bx bx-link text-info font-18"></i>
                    <span>{{ __('روابط خارجية للمرفقات (اختياري)') }}</span>
                </span>
                <button type="button" class="btn btn-sm btn-outline-info je-add-link-btn">
                    <i class="icon-base bx bx-plus me-1"></i>
                    <span>{{ __('إضافة رابط') }}</span>
                </button>
            </div>
            <div class="je-links-container d-flex flex-column gap-2"></div>
        </div>

        <!-- Existing Saved Attachments -->
        @if($existingAttachments->isNotEmpty())
            <div class="border-top pt-3 mt-3">
                <div class="small fw-semibold text-heading mb-2">{{ __('المرفقات المحفوظة') }}</div>
                <div class="d-flex flex-column gap-2">
                    @foreach($existingAttachments as $att)
                        <div class="je-attachment-chip" data-attachment-id="{{ $att->id }}">
                            <div class="d-flex align-items-center gap-2 min-w-0">
                                <i class="icon-base bx {{ $att->icon_class }} font-22 flex-shrink-0"></i>
                                <div class="min-w-0">
                                    <a href="{{ $att->url }}" target="_blank" rel="noopener" class="fw-semibold text-heading text-truncate d-block">
                                        {{ $att->display_name }}
                                    </a>
                                    <div class="small text-muted">
                                        @if($att->isLink())
                                            <span>{{ __('رابط خارجي') }}</span>
                                        @elseif($att->formatted_size)
                                            <span>{{ $att->formatted_size }}</span>
                                        @endif
                                        @if($att->uploader)
                                            <span class="mx-1">·</span>
                                            <span>{{ $att->uploader->name }}</span>
                                        @endif
                                        <span class="mx-1">·</span>
                                        <span>{{ $att->created_at?->format('Y-m-d H:i') }}</span>
                                    </div>
                                </div>
                            </div>
                            <div class="d-flex align-items-center gap-1 flex-shrink-0">
                                <a href="{{ $att->url }}" target="_blank" rel="noopener" class="btn btn-sm btn-icon btn-outline-primary" title="{{ $att->isLink() ? __('فتح الرابط') : __('عرض / تحميل') }}">
                                    <i class="icon-base bx {{ $att->isLink() ? 'bx-link-external' : 'bx-download' }}"></i>
                                </a>
                                @can('accounting.journal-entries.edit')
                                    @if($entryIdForAttachments)
                                        <button type="button"
                                                class="btn btn-sm btn-icon btn-outline-danger je-delete-existing-attachment"
                                                data-url="{{ route('accounting.journal-entries.attachments.destroy', [$entryIdForAttachments, $att->id]) }}"
                                                title="{{ __('حذف المرفق') }}">
                                            <i class="icon-base bx bx-trash"></i>
                                        </button>
                                    @endif
                                @endcan
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
</div>

@once
<script>
document.addEventListener('DOMContentLoaded', function () {
    function formatBytes(bytes) {
        if (bytes >= 1048576) return (bytes / 1048576).toFixed(2) + ' MB';
        if (bytes >= 1024) return (bytes / 1024).toFixed(1) + ' KB';
        return bytes + ' B';
    }

    function fileIcon(name) {
        const ext = (name.split('.').pop() || '').toLowerCase();
        if (ext === 'pdf') return 'bxs-file-pdf text-danger';
        if (['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg'].includes(ext)) return 'bxs-image text-success';
        if (['xls', 'xlsx', 'csv'].includes(ext)) return 'bxs-spreadsheet text-success';
        if (['doc', 'docx'].includes(ext)) return 'bxs-file-doc text-primary';
        if (['zip', 'rar', '7z'].includes(ext)) return 'bxs-file-archive text-warning';
        return 'bxs-file text-secondary';
    }

    document.querySelectorAll('.je-attachments-card').forEach(function (card) {
        const dropzone = card.querySelector('.je-dropzone');
        const fileInput = card.querySelector('.je-file-input');
        const listEl = card.querySelector('.je-selected-files');
        const addLinkBtn = card.querySelector('.je-add-link-btn');
        const linksContainer = card.querySelector('.je-links-container');
        let selectedFiles = [];
        let linkIdx = 0;

        function syncInputFiles() {
            const dt = new DataTransfer();
            selectedFiles.forEach(f => dt.items.add(f));
            fileInput.files = dt.files;
        }

        function renderSelectedFiles() {
            listEl.innerHTML = '';
            selectedFiles.forEach(function (file, idx) {
                const row = document.createElement('div');
                row.className = 'je-attachment-chip';
                row.innerHTML = `
                    <div class="d-flex align-items-center gap-2 min-w-0">
                        <i class="icon-base bx ${fileIcon(file.name)} font-22 flex-shrink-0"></i>
                        <div class="min-w-0">
                            <div class="fw-semibold text-heading text-truncate">${file.name.replace(/</g, '&lt;')}</div>
                            <div class="small text-muted">${formatBytes(file.size)}</div>
                        </div>
                    </div>
                    <button type="button" class="btn btn-sm btn-icon btn-outline-danger flex-shrink-0" title="حذف">
                        <i class="icon-base bx bx-x"></i>
                    </button>
                `;
                row.querySelector('button').addEventListener('click', function () {
                    selectedFiles.splice(idx, 1);
                    syncInputFiles();
                    renderSelectedFiles();
                });
                listEl.appendChild(row);
            });
        }

        function addFiles(files) {
            Array.from(files || []).forEach(function (f) {
                selectedFiles.push(f);
            });
            syncInputFiles();
            renderSelectedFiles();
        }

        if (dropzone && fileInput) {
            dropzone.addEventListener('click', function () {
                fileInput.click();
            });
            fileInput.addEventListener('change', function () {
                addFiles(fileInput.files);
            });
            ['dragenter', 'dragover'].forEach(function (evt) {
                dropzone.addEventListener(evt, function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    dropzone.classList.add('is-dragover');
                });
            });
            ['dragleave', 'drop'].forEach(function (evt) {
                dropzone.addEventListener(evt, function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    dropzone.classList.remove('is-dragover');
                });
            });
            dropzone.addEventListener('drop', function (e) {
                addFiles(e.dataTransfer?.files);
            });
        }

        if (addLinkBtn && linksContainer) {
            addLinkBtn.addEventListener('click', function () {
                const i = linkIdx++;
                const row = document.createElement('div');
                row.className = 'row g-2 align-items-center';
                row.innerHTML = `
                    <div class="col-12 col-md-4">
                        <input type="text" name="attachment_links[${i}][title]" class="form-control form-control-sm" placeholder="اسم الرابط (اختياري)">
                    </div>
                    <div class="col-10 col-md-7">
                        <input type="url" name="attachment_links[${i}][url]" class="form-control form-control-sm" placeholder="https://..." dir="ltr">
                    </div>
                    <div class="col-2 col-md-1 text-center">
                        <button type="button" class="btn btn-sm btn-icon btn-outline-danger">
                            <i class="icon-base bx bx-trash"></i>
                        </button>
                    </div>
                `;
                row.querySelector('button').addEventListener('click', function () {
                    row.remove();
                });
                linksContainer.appendChild(row);
            });
        }

        card.querySelectorAll('.je-delete-existing-attachment').forEach(function (btn) {
            btn.addEventListener('click', function () {
                if (!window.confirm('هل أنت متأكد من حذف هذا المرفق؟')) {
                    return;
                }
                const url = btn.dataset.url;
                const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
                fetch(url, {
                    method: 'DELETE',
                    headers: {
                        'X-CSRF-TOKEN': token,
                        'Accept': 'application/json',
                    },
                })
                .then(r => r.json())
                .then(function (res) {
                    if (res.success) {
                        btn.closest('.je-attachment-chip')?.remove();
                    } else {
                        alert(res.message || 'تعذر حذف المرفق.');
                    }
                })
                .catch(() => alert('تعذر حذف المرفق.'));
            });
        });
    });
});
</script>
@endonce
