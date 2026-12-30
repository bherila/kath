<section class="mb-8 border-b border-border pb-6 wrap-anywhere" aria-labelledby="restore-heading">
    <a href="{{ route('admin.posts.edit', $post) }}" class="link">Details</a>
    <h1 id="restore-heading" class="mt-3 text-2xl font-bold tracking-tight">{{ $version->published ? 'Published' : 'Draft' }} version from {{ $version->created_at->format('M j, Y, g:i a') }} UTC</h1>
    <p class="mt-2">Restoring replaces the draft. Any new work is saved in Earlier versions first. Nothing goes live until you publish.</p>
    @if ($version->details === null)
        <p class="notice mt-4">This version saved only the content. The current draft details will be kept.</p>
    @endif
    @if (array_key_exists('cover', $version->details ?? []) && (! $post->isPage() || $version->details['cover']))
        <div class="mt-4">{{ $post->isPage() ? 'Share image' : 'Cover image' }} @include('admin.cover-value', ['cover' => $version->details['cover'], 'crop' => ! $post->isPage()])</div>
    @elseif ($version->details !== null && ! $post->isPage())
        <p class="mt-4">This version predates covers. The current draft cover will be kept.</p>
    @endif
    @if ($version->details['seo'] ?? null)
        <p class="mt-4 font-medium">Search and sharing</p>
        <p class="whitespace-pre-line">{{ \App\View\PageMeta::describe($version->details['seo']) }}</p>
    @endif
    @if ($errors->any())<p class="notice notice-error mt-4" role="alert">{{ $errors->first() }}</p>@endif
    <form class="mt-5" method="POST" action="{{ route('admin.posts.versions.restore', [$post, $version]) }}">
        @csrf
        <input type="hidden" name="revision" value="{{ $post->draft_revision }}">
        @if ($post->isPage())
            @if ($addressConflict)
                <p class="notice mb-3"><strong>Address taken.</strong> <code>{{ $post->page_path }}</code> is unavailable. Keep <code>{{ $currentPath }}</code> or enter another address for the draft.</p>
                <label class="field-label">Address for the draft
                    <input name="page_path" value="{{ old('page_path', $currentPath) }}" required maxlength="190" class="field mb-4 max-w-sm">
                </label>
            @else
                <p class="mb-4">Address for the draft <code>{{ $post->page_path }}</code></p>
            @endif
        @endif
        <button class="button min-h-11">Restore to draft</button>
    </form>
    <h2 class="mt-6 text-sm font-semibold text-muted-foreground">Preview</h2>
</section>
