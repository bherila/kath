@php
    $key = \App\Collections\Choices::scalar($image['key'] ?? null);
    $selectedAsset = $assets->firstWhere('key', $key);
@endphp
<div class="mt-1 flex flex-wrap items-center gap-3 rounded border border-border p-3" data-asset>
    @if ($type !== 'file')
        <img class="h-20 w-28 rounded object-cover" alt="" @if ($selectedAsset?->widths) src="{{ route('media',[$key,min($selectedAsset->widths)]) }}" @else hidden @endif>
    @endif
    <div class="min-w-0 flex-1 basis-48">
        <select class="field min-h-11" name="{{ $assetName }}[key]" aria-label="{{ $field['label'] }}">
            <option value="">Choose from library…</option>
            @if ($key && !$selectedAsset)<option value="{{ $key }}" selected>Unavailable upload · Clear or replace</option>@endif
            @foreach ($assets as $asset)
                <option value="{{ $asset->key }}" @selected($key === $asset->key)
                    @if ($asset->widths) data-src="{{ route('media',[$asset->key,min($asset->widths)]) }}" @endif>{{ $asset->name }}</option>
            @endforeach
        </select>
        @if ($key && !$selectedAsset)<p class="field-error">This upload is unavailable. Choose another.</p>@endif
        @if ($type !== 'file')
            <label class="field-hint mt-2 block">Image description
                <input class="field text-foreground" name="{{ $assetName }}[alt]" maxlength="500" value="{{ \App\Collections\Choices::scalar($image['alt'] ?? null) }}">
            </label>
        @endif
    </div>
    @if ($gallery)<button type="button" class="link min-h-11" data-remove-image>Remove image</button>@endif
</div>
