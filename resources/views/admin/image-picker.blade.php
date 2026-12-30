<details @if ($pickerId ?? true) id="photo-picker" @endif data-image-picker data-url="{{ route('admin.media.pick') }}">
    <summary class="button-quiet min-h-11 cursor-pointer">Choose from library</summary>
    <label class="field-label mt-4 block">Search images
        <input class="field font-normal" type="search" autocomplete="off">
    </label>
    <p class="field-hint mt-2" role="status"></p>
    <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3" data-results></div>
    <button type="button" class="button-quiet mt-3" hidden>Show more</button>
</details>
@once
    @push('scripts')
        @vite('resources/js/editor/images.ts')
    @endpush
@endonce
