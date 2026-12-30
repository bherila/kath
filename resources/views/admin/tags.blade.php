{{-- $sets: what each [data-tags] text box on this page can insert. App\View\Tags builds the choices. --}}
@foreach ($sets as $name => $choices)
    <script type="application/json" data-tag-set="{{ $name }}" @cspNonce>{!! json_encode($choices, JSON_HEX_TAG | JSON_THROW_ON_ERROR) !!}</script>
@endforeach
@vite('resources/js/editor/tags.ts')
