@php
    $rows = old('categories', collect($site['categories'])->map(fn ($label, $slug) => compact('label', 'slug'))->values()->all());
@endphp
<p class="field-hint">Renaming a category keeps its address. New addresses are permanent. Before removing one, take it out of posts, drafts and menus.</p>
@include('admin.settings.rows', ['group' => 'categories', 'isCategory' => true, 'rows' => $rows ?: []])
