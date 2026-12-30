@php
    $key = \App\Collections\Choices::scalar($image['key'] ?? null);
    $photo = $photos->get($key);
@endphp
<fieldset class="mt-1 min-w-0 space-y-3 rounded border border-border p-3" data-asset data-image
          data-url="{{ route('admin.photos.store', absolute: false) }}"
          data-side="{{ \App\Uploads\PhotoCopies::MAX_SIDE }}" data-bytes="{{ \App\Http\Requests\StoreFileRequest::maxBytes() }}">
    <legend class="sr-only">{{ $field['label'] }}</legend>
    <input type="hidden" name="{{ $assetName }}[key]" value="{{ $key }}">
    @if ($key !== '' && !$photo)<p class="field-error">This image is unavailable. Choose another or remove it.</p>@endif
    <div class="flex flex-wrap items-center gap-3" data-chosen @if ($key === '') hidden @endif>
        <img class="h-20 w-28 rounded object-cover" alt="" @if ($photo?->widths) src="{{ route('media', [$key, min($photo->widths)]) }}" @else hidden @endif>
        <p class="min-w-0 flex-1 text-sm font-medium wrap-anywhere" data-name>{{ $photo?->name }}</p>
        @unless ($gallery)<button type="button" class="link min-h-11 text-destructive" data-clear>Remove</button>@endunless
        <label class="field-hint block w-full">Description for blind readers
            <input class="field min-h-11 text-foreground" name="{{ $assetName }}[alt]" maxlength="500" value="{{ \App\Collections\Choices::scalar($image['alt'] ?? null) }}">
        </label>
    </div>
    <div class="flex flex-wrap items-start gap-2">
        @include('admin.image-picker', ['pickerId' => false])
        <label class="button-quiet min-h-11 cursor-pointer has-focus-visible:ring-2">
            Upload <input class="sr-only" type="file" accept="image/*" data-upload>
        </label>
        @if ($gallery)<button type="button" class="link min-h-11 text-destructive" data-remove-image>Remove</button>@endif
    </div>
    <p data-message class="field-hint empty:hidden" role="status"></p>
</fieldset>
