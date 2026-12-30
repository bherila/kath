@include('admin.status')
@if ($errors->any())
    <div role="alert" class="notice notice-error my-4">
        <strong>Changes weren’t saved.</strong>
        <ul>@foreach ($errors->all() as $problem)<li>{{ $problem }}</li>@endforeach</ul>
        @error('revision')<a class="link" href="{{ url()->current() }}" target="_blank" rel="noopener">Compare the latest version in another tab</a>@enderror
    </div>
@endif
