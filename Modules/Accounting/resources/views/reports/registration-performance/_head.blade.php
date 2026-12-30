{{-- Numbered title of a section --}}
<div class="rp-head">
    <span class="rp-idx"></span>
    <div class="rp-txt"><h3>{{ $title }}</h3><p>{{ $sub }}</p></div>
    @isset($legend)
        <div class="rp-legend">
            @foreach($legend as $tone => $label)
                <span class="tone-{{ $tone }}"><i></i>{{ $label }}</span>
            @endforeach
        </div>
    @endisset
</div>
