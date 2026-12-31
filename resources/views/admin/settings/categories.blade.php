@php
    $rows = old('categories', collect($site['categories'])->map(fn ($label, $slug) => compact('label', 'slug') + ['page_id' => $site['category_pages'][$slug] ?? null])->values()->all());
    $pages = \App\Models\Post::whereNotNull('page_path')->where('page_path', '!=', '/')
        ->where(fn ($query) => $query->whereNotNull('published_at')->orWhereIn('id', array_values($site['category_pages'])))
        ->orderBy('title')->get(['id', 'title', 'published_at'])
        ->mapWithKeys(fn ($page) => [$page->id => $page->title.($page->isPublished() ? '' : ' (offline)')]);
@endphp
<p class="field-hint">Renaming a category keeps its address. New addresses are permanent. Before removing one, take it out of posts, drafts and menus.</p>
<p class="field-hint mt-2">Shows can put one of your pages at a category’s address. Add a Posts by category block to that page to keep the list.</p>
@include('admin.settings.rows', ['group' => 'categories', 'isCategory' => true, 'rows' => $rows ?: []])
