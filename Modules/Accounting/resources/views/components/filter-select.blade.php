{{-- One dropdown of a filters card. The options are an array of value => label; "all" is the label of the empty choice. --}}
@props(['id', 'label', 'all', 'options' => []])

<div {{ $attributes->class('col-12 col-sm-6 col-lg') }}>
    <label for="{{ $id }}" class="form-label fw-semibold text-heading small mb-1">{{ $label }}</label>
    <select id="{{ $id }}" class="select2 form-select" data-placeholder="{{ $all }}" data-allow-clear="true">
        <option value="">{{ $all }}</option>
        @foreach($options as $value => $text)
            <option value="{{ $value }}">{{ $text }}</option>
        @endforeach
    </select>
</div>
