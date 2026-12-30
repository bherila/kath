@if ($incoming)
    <h2 class="mt-4 font-semibold">Used by published items</h2>
    <ul class="mt-2">
        @foreach ($incoming as $url => $name)<li><a class="link" href="{{ $url }}">{{ $name }}</a></li>@endforeach
    </ul>
@endif
