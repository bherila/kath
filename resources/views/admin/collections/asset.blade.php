@php
    $key = \App\Collections\Choices::scalar($image['key'] ?? null);
    $selectedAsset = $assets->firstWhere('key', $key);
@endphp
<div class="mt-1 rounded border border-border p-3" data-asset>
    <select class="field min-h-11" name="{{ $assetName }}[key]" aria-label="{{ $field['label'] }}">
        <option value="">Choose from library…</option>
        @if ($key && !$selectedAsset)<option value="{{ $key }}" selected>Unavailable upload · Clear or replace</option>@endif
        @foreach ($assets as $asset)
            <option value="{{ $asset->key }}" @selected($key === $asset->key)>{{ $asset->name }}</option>
        @endforeach
    </select>
    @if ($key && !$selectedAsset)<p class="field-error">This upload is unavailable. Choose another.</p>@endif
</div>
