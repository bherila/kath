@php
    $key = \App\Collections\Choices::scalar($value['key'] ?? null);
    $ends = \App\Collections\Choices::scalar($value['ends'] ?? null) ?: 'hidden';
@endphp
<fieldset class="mt-1 min-w-0 rounded border border-border p-3" data-track-field
          data-url="{{ route('admin.tracks.store', absolute: false) }}" data-bytes="{{ \App\Http\Requests\StoreFileRequest::maxBytes() }}">
    <legend class="sr-only">{{ $field['label'] }}</legend>
    <div class="flex flex-wrap items-center gap-2">
        <select class="field mt-0 min-h-11 min-w-0 flex-1" name="{{ $name }}[key]" aria-label="{{ $field['label'] }}">
            <option value="">Choose from library…</option>
            @if ($key && ! $assets->contains('key', $key))<option value="{{ $key }}" selected>Unavailable upload · Clear or replace</option>@endif
            @foreach ($assets as $asset)
                <option value="{{ $asset->key }}" @selected($key === $asset->key)>{{ $asset->name }}</option>
            @endforeach
        </select>
        <label class="button-quiet min-h-11 cursor-pointer has-focus-visible:ring-2">
            Upload GPX <input class="sr-only" type="file" accept=".gpx" data-upload>
        </label>
    </div>
    <label class="field-label mt-3 block">Start and end
        <select class="field min-h-11 font-normal" name="{{ $name }}[ends]">
            <option value="hidden">Hide, if either is near home</option>
            <option value="shown" @selected($ends === 'shown')>Show</option>
        </select>
    </label>
    <p data-message class="field-hint empty:hidden" role="status"></p>
</fieldset>
@pushOnce('scripts', 'images')
    @vite('resources/js/editor/images.ts')
@endPushOnce
