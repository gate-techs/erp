@foreach(['success', 'warning'] as $level)
    @if(session($level))
        <div class="alert alert-{{ $level }}" role="alert">{{ session($level) }}</div>
    @endif
@endforeach
@if($errors->any())
    <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
@endif
