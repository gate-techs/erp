@php
    $editing = isset($package);
    $existingFeatures = old('features', $editing ? ($package->features ?? []) : []);
    $existingVideos   = old('videos', $editing ? ($package->videos ?? []) : []);
@endphp

@if ($errors->any())
    <div class="alert alert-danger mb-4">
        <ul class="mb-0">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<form method="POST" action="{{ $editing ? route('packages.update', $package) : route('packages.store') }}" enctype="multipart/form-data">
    @csrf
    @if ($editing)
        @method('PUT')
    @endif

    <div class="row g-4">
        <!-- Main Column (Tabs + Features) -->
        <div class="col-12 col-lg-8">
            <!-- Tabs Card: English | عربي | الفيديوهات -->
            <div class="card shadow-sm border-0 mb-4">
                <div class="px-4 pt-3">
                    <ul class="nav nav-tabs border-bottom" role="tablist" style="margin:0;">
                        <li class="nav-item">
                            <button type="button" class="nav-link active fw-semibold" data-bs-toggle="tab" data-bs-target="#tab-en" role="tab">
                                English
                            </button>
                        </li>
                        <li class="nav-item">
                            <button type="button" class="nav-link fw-semibold" data-bs-toggle="tab" data-bs-target="#tab-ar" role="tab">
                                عربي
                            </button>
                        </li>
                        <li class="nav-item">
                            <button type="button" class="nav-link fw-semibold" data-bs-toggle="tab" data-bs-target="#tab-gallery" role="tab">
                                {{ __('Image Gallery') }}
                            </button>
                        </li>
                        <li class="nav-item">
                            <button type="button" class="nav-link fw-semibold" data-bs-toggle="tab" data-bs-target="#tab-videos" role="tab">
                                {{ __('Videos') }}
                            </button>
                        </li>
                    </ul>
                </div>

                <div class="card-body p-4">
                    <div class="tab-content p-0">
                        <!-- English Tab -->
                        <div class="tab-pane fade show active" id="tab-en" role="tabpanel">
                            <div class="mb-3">
                                <label class="form-label fw-semibold text-heading" for="title_en">
                                    {{ __('Package Name [English]') }} <span class="text-danger">*</span>
                                </label>
                                <input type="text" name="title_en" id="title_en" dir="ltr" maxlength="191"
                                    class="form-control @error('title_en') is-invalid @enderror"
                                    value="{{ old('title_en', $editing ? ($package->translate('en')?->title ?? '') : '') }}" required>
                            </div>
                            <div>
                                <label class="form-label fw-semibold text-heading" for="body_en">
                                    {{ __('Package Details [English]') }}
                                </label>
                                <textarea name="body_en" id="body_en" rows="5" dir="ltr" class="form-control">{{ old('body_en', $editing ? ($package->translate('en')?->body ?? '') : '') }}</textarea>
                            </div>
                        </div>

                        <!-- Arabic Tab -->
                        <div class="tab-pane fade" id="tab-ar" role="tabpanel">
                            <div class="mb-3">
                                <label class="form-label fw-semibold text-heading" for="title_ar">
                                    {{ __('Package Name [Arabic]') }} <span class="text-danger">*</span>
                                </label>
                                <input type="text" name="title_ar" id="title_ar" dir="rtl" maxlength="191"
                                    class="form-control @error('title_ar') is-invalid @enderror"
                                    value="{{ old('title_ar', $editing ? ($package->translate('ar')?->title ?? '') : '') }}" required>
                            </div>
                            <div>
                                <label class="form-label fw-semibold text-heading" for="body_ar">
                                    {{ __('Package Details [Arabic]') }}
                                </label>
                                <textarea name="body_ar" id="body_ar" rows="5" dir="rtl" class="form-control">{{ old('body_ar', $editing ? ($package->translate('ar')?->body ?? '') : '') }}</textarea>
                            </div>
                        </div>

                        <!-- Gallery Tab -->
                        <div class="tab-pane fade" id="tab-gallery" role="tabpanel">
                            <label class="form-label fw-semibold text-heading" for="pkg_images">{{ __('Upload Images') }}</label>
                            <input type="file" name="images[]" id="pkg_images" accept="image/*" multiple
                                class="form-control @error('images') is-invalid @enderror @error('images.*') is-invalid @enderror">
                            <small class="text-muted">{{ __('JPG, PNG, WEBP — max 4MB each.') }}</small>
                            <div class="row g-2 mt-2" id="galleryPreview">
                                @foreach (($editing ? $package->images_urls : []) as $img)
                                    <div class="col-4 col-md-3 gallery-item">
                                        <div class="position-relative border rounded overflow-hidden">
                                            <img src="{{ $img['url'] }}" class="w-100" style="height:110px;object-fit:cover;" alt="">
                                            <input type="hidden" name="keep_images[]" value="{{ $img['path'] }}">
                                            <button type="button" class="btn btn-sm btn-danger position-absolute top-0 end-0 m-1 p-1 lh-1 btn-remove-gallery" title="{{ __('Delete') }}">
                                                <i class="icon-base bx bx-x"></i>
                                            </button>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                            <div class="row g-2 mt-1" id="galleryNewPreview"></div>
                        </div>

                        <!-- Videos Tab -->
                        <div class="tab-pane fade" id="tab-videos" role="tabpanel">
                            <div id="videosContainer"></div>
                            <div class="text-center mt-3">
                                <button type="button" id="btnAddVideo" class="btn btn-primary btn-sm px-4">
                                    <i class="icon-base bx bx-plus me-1"></i>{{ __('Add More') }}
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Features Card -->
            <div class="card shadow-sm border-0">
                <div class="card-header border-bottom py-3">
                    <h6 class="card-title mb-0 fw-bold text-heading">{{ __('Features') }}</h6>
                </div>
                <div class="card-body p-4">
                    <div id="featuresContainer"></div>
                    <div class="text-center mt-3">
                        <button type="button" id="btnAddFeature" class="btn btn-primary btn-sm px-4">
                            <i class="icon-base bx bx-plus me-1"></i>{{ __('Add More') }}
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Sidebar Column (Nursery, Pricing, Sort, Status) -->
        <div class="col-12 col-lg-4">
            <!-- Cover Image Card -->
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-body p-4">
                    <label class="form-label fw-bold text-heading mb-2" for="pkg_image">{{ __('Image') }}</label>
                    <div class="border rounded d-flex align-items-center justify-content-center bg-lighter mb-2 overflow-hidden" style="height:160px;">
                        <img id="pkg_image_preview" src="{{ $editing ? $package->image_url : '' }}" class="w-100 h-100 {{ $editing && $package->image ? '' : 'd-none' }}" style="object-fit:cover;" alt="">
                        <i id="pkg_image_placeholder" class="icon-base bx bx-image fs-1 text-muted {{ $editing && $package->image ? 'd-none' : '' }}"></i>
                    </div>
                    <input type="file" name="image" id="pkg_image" accept="image/*" class="form-control @error('image') is-invalid @enderror">
                    @if ($editing && $package->image)
                        <div class="form-check mt-2">
                            <input class="form-check-input" type="checkbox" name="remove_image" value="1" id="remove_image">
                            <label class="form-check-label small" for="remove_image">{{ __('Remove current image') }}</label>
                        </div>
                    @endif
                </div>
            </div>
            <!-- Nursery Card -->
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-body p-4">
                    <label class="form-label fw-bold text-heading mb-2" for="nursery_id">
                        {{ __('Nursery') }} <span class="text-danger">*</span>
                    </label>
                    <select name="nursery_id" id="nursery_id" class="form-select select2" data-placeholder="{{ __('Select Nursery') }}" required>
                        <option value="">{{ __('Select Nursery') }}</option>
                        @foreach ($nurseries as $nursery)
                            <option value="{{ $nursery->id }}" @selected(old('nursery_id', $editing ? $package->nursery_id : ($nurseries->count() === 1 ? $nurseries->first()->id : '')) == $nursery->id)>
                                {{ $nursery->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            <!-- Pricing Card -->
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-header border-bottom py-3">
                    <h6 class="card-title mb-0 fw-bold text-heading">{{ __('Pricing') }}</h6>
                </div>
                <div class="card-body p-4">
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-heading" for="pkg_price">
                            {{ __('Price') }} <span class="text-danger">*</span>
                        </label>
                        <input type="number" step="0.001" min="0" name="price" id="pkg_price" dir="ltr"
                            class="form-control" value="{{ old('price', $editing ? $package->price : '') }}" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-heading" for="pkg_discount">
                            {{ __('Discount Value') }}
                        </label>
                        <input type="number" step="0.001" min="0" name="discount" id="pkg_discount" dir="ltr"
                            class="form-control" value="{{ old('discount', $editing ? $package->discount : 0) }}">
                    </div>
                    <div class="p-2 rounded bg-label-success d-flex justify-content-between align-items-center">
                        <span class="small fw-semibold text-success">{{ __('Total After Discount') }}</span>
                        <strong class="text-success" id="pkg_total_preview" dir="ltr">0.00</strong>
                    </div>
                </div>
            </div>

            <!-- Sort Order Card -->
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-body p-4">
                    <label class="form-label fw-bold text-heading mb-2" for="pkg_sort">{{ __('Sort Order') }}</label>
                    <input type="number" step="1" min="0" name="sort" id="pkg_sort" dir="ltr"
                        class="form-control" value="{{ old('sort', $editing ? $package->sort : 0) }}">
                </div>
            </div>

            <!-- Status Card -->
            <div class="card shadow-sm border-0">
                <div class="card-header border-bottom py-3">
                    <h6 class="card-title mb-0 fw-bold text-heading">{{ __('Status') }}</h6>
                </div>
                <div class="card-body p-4">
                    <label class="form-label fw-semibold text-heading" for="pkg_status">{{ __('Status') }}</label>
                    <select name="status" id="pkg_status" class="form-select select2" data-allow-clear="false">
                        <option value="1" @selected(old('status', $editing ? ($package->status ? 1 : 0) : 1) == 1)>{{ __('Active') }}</option>
                        <option value="0" @selected(old('status', $editing ? ($package->status ? 1 : 0) : 1) == 0)>{{ __('Inactive') }}</option>
                    </select>
                </div>
            </div>
        </div>
    </div>

    <!-- Bottom Action Bar -->
    <div class="d-flex justify-content-end gap-2 mt-4 mb-4">
        <a href="{{ route('packages.index') }}" class="btn btn-label-secondary px-4">{{ __('Cancel') }}</a>
        <button type="submit" class="btn btn-primary px-5 d-flex align-items-center gap-2 shadow-sm">
            <i class="icon-base bx bx-check-square font-18"></i>
            <span>{{ $editing ? __('Save Changes') : __('Add New') }}</span>
        </button>
    </div>
</form>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const featuresContainer = document.getElementById('featuresContainer');
    const videosContainer = document.getElementById('videosContainer');

    function appendRepeaterRow(container, inputName, value, placeholder) {
        const div = document.createElement('div');
        div.className = 'input-group mb-2 repeater-row';
        div.innerHTML = `
            <input type="text" name="${inputName}[]" class="form-control" placeholder="${placeholder}">
            <button type="button" class="btn btn-outline-danger btn-remove-row" title="{{ __('Delete') }}">
                <i class="icon-base bx bx-trash"></i>
            </button>
        `;
        div.querySelector('input').value = value || '';
        container.appendChild(div);
    }

    const existingFeatures = @json(array_values($existingFeatures));
    if (existingFeatures.length) {
        existingFeatures.forEach(f => appendRepeaterRow(featuresContainer, 'features', f, "{{ __('Feature') }}..."));
    } else {
        appendRepeaterRow(featuresContainer, 'features', '', "{{ __('Feature') }}...");
    }

    const existingVideos = @json(array_values($existingVideos));
    if (existingVideos.length) {
        existingVideos.forEach(v => appendRepeaterRow(videosContainer, 'videos', v, "https://..."));
    } else {
        appendRepeaterRow(videosContainer, 'videos', '', "https://...");
    }

    document.getElementById('btnAddFeature').addEventListener('click', () => {
        appendRepeaterRow(featuresContainer, 'features', '', "{{ __('Feature') }}...");
    });
    document.getElementById('btnAddVideo').addEventListener('click', () => {
        appendRepeaterRow(videosContainer, 'videos', '', "https://...");
    });

    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.btn-remove-row');
        if (btn) btn.closest('.repeater-row').remove();
    });

    document.getElementById('pkg_image').addEventListener('change', function () {
        const file = this.files[0];
        const img = document.getElementById('pkg_image_preview');
        const ph = document.getElementById('pkg_image_placeholder');
        if (file) { img.src = URL.createObjectURL(file); img.classList.remove('d-none'); ph.classList.add('d-none'); }
    });
    document.getElementById('pkg_images').addEventListener('change', function () {
        const box = document.getElementById('galleryNewPreview');
        box.innerHTML = '';
        Array.from(this.files).forEach(file => {
            const col = document.createElement('div');
            col.className = 'col-4 col-md-3';
            col.innerHTML = '<div class="border rounded overflow-hidden"><img class="w-100" style="height:110px;object-fit:cover;" alt=""></div>';
            col.querySelector('img').src = URL.createObjectURL(file);
            box.appendChild(col);
        });
    });
    document.addEventListener('click', function (e) {
        const g = e.target.closest('.btn-remove-gallery');
        if (g) g.closest('.gallery-item').remove();
    });

    function updateTotalPreview() {
        const price = parseFloat(document.getElementById('pkg_price').value) || 0;
        const discount = parseFloat(document.getElementById('pkg_discount').value) || 0;
        const total = Math.max(0, price - discount);
        document.getElementById('pkg_total_preview').textContent = total.toFixed(2);
    }
    document.getElementById('pkg_price').addEventListener('input', updateTotalPreview);
    document.getElementById('pkg_discount').addEventListener('input', updateTotalPreview);
    updateTotalPreview();
});
</script>
@endpush
