{{-- What a search result and a shared link look like. Services may shorten or replace the text. --}}
<div class="min-w-0 rounded-lg border border-border p-4 wrap-anywhere" data-search-preview>
    <p class="text-sm text-muted-foreground">{{ $address }}</p>
    <p class="text-lg font-medium text-primary" data-preview-title>{{ \App\View\PageMeta::fullTitle($meta['title'], $meta['site_name']) }}</p>
    <p class="text-sm" data-preview-description>{{ $meta['description'] }}</p>
    @if ($meta['image'] ?? null)
        <img class="mt-3 aspect-[1.91] w-full max-w-60 rounded-lg object-cover" src="{{ route('media', [$meta['image']['key'], min($meta['image']['widths'])]) }}" alt="Share image">
    @endif
    @if ($meta['hidden'])<p class="mt-2 text-sm font-medium">Hidden from search engines</p>@endif
</div>
