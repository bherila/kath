@php
    $published = $live->isPublished();
    $changed = $published && ($post->seo !== $live->seo || ($page && $post->cover !== $live->cover));
    $auto = ['title' => $shared['title'] ?? $post->title, 'description' => $shared['description'] ?? $post->summaryText(), 'site_name' => $shared['site_name'] ?? true];
    $preview = ['title' => \App\View\Tags::inPost($post, $post->seo['title'] ?? $auto['title']), 'description' => \App\View\Tags::inPost($post, $post->seo['description'] ?? $auto['description']),
        'site_name' => $post->seo['site_name'] ?? $auto['site_name'], 'hidden' => false, 'image' => null];
@endphp
<details id="search-sharing" class="rounded-lg border border-border p-4" @if ($changed || $post->seo || ($page && $post->cover) || $errors->hasAny(['seo.*', 'seo', 'cover', 'cover.*'])) open @endif>
    <summary class="min-h-11 cursor-pointer py-2 font-semibold">Search and sharing</summary>
    <div class="mt-2 space-y-4">
        <p class="field-hint">Leave a field blank to use the text shown in it.</p>
        @include('admin.search-preview', ['meta' => $preview, 'address' => \App\Models\Site::current()->primary_host.$post->publicPath()])
        @include('admin.meta-fields', ['name' => 'seo', 'meta' => $post->seo ?? [], 'titleMax' => 150, 'descriptionMax' => 500, 'tags' => 'details'])
        @include('admin.live-value', ['key' => 'seo', 'undo' => false])
        @if ($page)@include('admin.trip-cover')@endif
    </div>
</details>
<script @cspNonce>
    (() => {
        const root = document.getElementById('search-sharing');
        const tags = Object.fromEntries(JSON.parse(document.querySelector('[data-tag-set=details]').textContent).map(tag => [tag.id, tag.value]));
        const fill = text => text.replace(/\{([^{}]+)\}/g, (match, id) => tags[id] ?? match);
        const { title, summary } = root.closest('form').elements;
        const own = { title: document.getElementById('seo-title'), description: document.getElementById('seo-description') };
        const siteName = root.querySelector('[type=checkbox][name="seo[site_name]"]');
        const format = @js(\App\Models\SiteSettings::read()['title_format']);
        const site = @js(\App\Models\SiteSettings::read()['name']);
        const shared = @js(['title' => isset($shared['title']), 'description' => isset($shared['description'])]);
        function update() {
            // A collection's pattern is filled on the server. Otherwise follow the title and summary.
            if (!shared.title) own.title.placeholder = title.value;
            if (!shared.description) own.description.placeholder = fill(summary.value);
            const text = fill(own.title.value.trim()) || own.title.placeholder;
            const parts = { '{page}': text, '{site}': site };
            root.querySelector('[data-preview-title]').textContent = siteName.checked ? format.replace(/\{(?:page|site)\}/g, key => parts[key]) : text;
            root.querySelector('[data-preview-description]').textContent = fill(own.description.value.trim()) || own.description.placeholder;
        }
        for (const input of [title, summary, own.title, own.description, siteName]) input.addEventListener('input', update);
        update();
    })();
</script>
