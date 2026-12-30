@extends('layouts.app')
@section('private','true')
@section('title','Layout & cards')
@section('content')
    @include('admin.collections.tabs')
    @php
        $write = route('admin.collections.layout.write', $collection);
        $types = \App\Collections\Fields::TYPES;
        $retry = old('action') === 'save' && is_string(old('bindings'));
        $value = function ($key, $default = '') use ($retry, $design) {
            $fallback = $design[$key] ?? $default;
            $input = $retry ? old($key, $fallback) : $fallback;
            return is_scalar($input) || $input === null ? $input : $fallback;
        };
        $bindings = $retry ? json_decode(old('bindings'), true) : $design['lines'];
        $bindings = is_array($bindings) && array_is_list($bindings) ? array_slice($bindings, 0, 60) : $design['lines'];
    @endphp
    <div class="grid min-w-0 gap-6 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
        <form id="layout-editor" method="post" action="{{ $write }}" class="min-w-0 space-y-6">
            @csrf
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="revision" value="{{ $value('revision',$revision) }}">
            <input type="hidden" name="sample" value="{{ $sample?->id }}">
            <input type="hidden" name="bindings">
            <section class="card min-w-0 space-y-4">
                <h2 class="text-xl font-semibold">Item page</h2>
                @if ($collection->system_key === 'trips')
                    <p class="field-hint">Trips open their existing stories. Choose which fields to show on list cards.</p>
                @else
                    <label class="field-label">Page address
                        <span class="mt-1 flex items-center gap-2 text-muted-foreground">
                            / <input class="field min-h-11 min-w-0" name="prefix" placeholder="places" maxlength="38" pattern="[a-z0-9]+(?:-[a-z0-9]+)*" value="{{ $value('prefix') }}"> <span class="truncate">/{{ $sample?->live['slug'] ?? 'item' }}</span>
                        </span>
                    </label>
                    <p class="field-hint">Leave blank for cards only. Changing the prefix redirects existing item addresses.</p>
                @endif
                <h3 class="font-semibold">Connected fields</h3>
                <p class="field-hint">Name is always the heading. Empty fields disappear. Check “On cards” to repeat a line in lists. Disconnecting keeps the item data.</p>
                <div id="bindings" class="space-y-3"></div>
                <div class="flex flex-wrap items-end gap-2">
                    <label class="field-label min-w-0 flex-1">Add a field
                        <select id="choose-field" class="field min-h-11 w-full">
                            @foreach ($fields as $id=>$field)
                                @if ($id !== 'title')
                                    <option value="{{ $id }}">{{ $field['label'] }} · {{ $types[$field['type']] }}</option>
                                @endif
                            @endforeach
                        </select>
                    </label>
                    <button id="connect" class="button-quiet min-h-11" type="button" disabled>Connect</button>
                </div>
                @if (count($fields) === 1)
                    <a class="link" href="{{ route('admin.collections.fields',$collection) }}">Publish more fields to connect them</a>
                @endif
            </section>
            <section class="card space-y-4">
                <h2 class="text-xl font-semibold">Repeated cards</h2>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="field-label">Sort by
                        <select name="sort" class="field min-h-11">
                            @foreach ($scalars as $id=>$field)
                                <option value="{{ $id }}" @selected($value('sort')===$id)>{{ $field['label'] }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field-label">Order
                        <select name="direction" class="field min-h-11">
                            <option value="asc" @selected($value('direction')==='asc')>Ascending</option>
                            <option value="desc" @selected($value('direction')==='desc')>Descending</option>
                        </select>
                    </label>
                    <label class="field-label">Limit
                        <input class="field min-h-11" type="number" name="limit" value="{{ $value('limit') }}" min="1" max="100" required>
                    </label>
                    <label class="field-label">Filter by
                        <select name="filter" class="field min-h-11">
                            <option value="">All published items</option>
                            @foreach ($scalars as $id=>$field)
                                <option value="{{ $id }}" @selected($value('filter')===$id)>{{ $field['label'] }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field-label">Condition
                        <select name="operator" class="field min-h-11">
                            @foreach (['='=>'Equals','>='=>'At least','<='=>'At most'] as $op=>$label)
                                <option value="{{ $op }}" @selected($value('operator')===$op)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field-label">Value
                        <input class="field min-h-11" name="match" maxlength="500" value="{{ $value('match') }}">
                        <span class="field-hint wrap-anywhere" id="filter-hint"></span>
                    </label>
                </div>
            </section>
            <section class="card space-y-4">
                <h2 class="text-xl font-semibold">Search and sharing</h2>
                @php
                    $saved = $design['meta'] ?? [];
                    $named = fn ($text) => \App\Collections\MetaPattern::decode($text, \App\View\Tags::definitions($collection));
                    foreach (['title', 'description'] as $key) {
                        if (isset($saved[$key])) $saved[$key] = $named($saved[$key]);
                    }
                    $saved['tags'] = array_map(fn ($tag) => ['content' => $named($tag['content'])] + $tag, $saved['tags'] ?? []);
                    $isTrips = $collection->system_key === 'trips';
                @endphp
                <p class="field-hint">{{ $isTrips ? 'Used by every trip. A trip’s own search title or description comes first.' : 'Used by every item page.' }} Leave blank for automatic text. A sentence, or a part between · or |, is left out when its field is empty.</p>
                @include('admin.tags', ['sets' => ['item' => \App\View\Tags::collection($collection, $sample)]])
                @include('admin.meta-fields', ['name' => 'meta', 'tags' => 'item', 'meta' => $saved, 'titleMax' => 300, 'descriptionMax' => 1000, 'noHide' => $isTrips,
                    'auto' => ['title' => '{'.$fields['title']['label'].'}', 'description' => $isTrips ? 'The trip’s summary' : 'The first long text, or the short facts', 'site_name' => true]])
                @php($images = array_filter($fields, fn ($field) => in_array($field['type'], ['image', 'gallery'], true)))
                @if ($images)
                    <label class="field-label block">Share image
                        <select name="meta[image]" class="field min-h-11">
                            <option value="">{{ $isTrips ? 'Cover image' : 'First image on the page' }}</option>
                            @foreach ($images as $id => $field)
                                @continue($isTrips && $id === 'cover')
                                <option value="{{ $id }}" @selected(old('meta.image', $saved['image'] ?? '') === $id)>{{ $field['label'] }}{{ $isTrips ? ', when there is no cover' : '' }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
            </section>
            <div class="flex flex-wrap items-center gap-3">
                <button class="button min-h-11" id="save-layout" disabled>Save draft &amp; preview</button>
                <p id="unsaved" class="field-hint" role="status"></p>
                <noscript>Enable JavaScript to edit connections.</noscript>
            </div>
        </form>
        <aside class="min-w-0 space-y-5">
            <section class="card space-y-4">
                <h2 class="text-xl font-semibold">{{ $pending ? 'Saved draft' : 'Live layout' }} · Preview</h2>
                @if ($samples->total())
                    <form method="get" class="flex flex-wrap items-end gap-2">
                        <label class="field-label min-w-0 flex-1">Preview with
                            <select class="field min-h-11 w-full" name="sample">
                                @if ($sample && !$samples->contains('id',$sample->id))
                                    <option value="{{ $sample->id }}">{{ $sample->live['values']['title'] }}</option>
                                @endif
                                @foreach ($samples as $choice)
                                    <option value="{{ $choice->id }}" @selected($choice->id===$sample?->id)>{{ $choice->sample_title }}</option>
                                @endforeach
                            </select>
                        </label>
                        <input type="hidden" name="samples" value="{{ $samples->currentPage() }}">
                        <button class="button-quiet min-h-11">Preview</button>
                    </form>
                    {{ $samples->links('partials.pagination',['previousLabel'=>'Previous items','nextLabel'=>'More items']) }}
                    @if ($detail)
                        <div class="rounded-lg border border-border p-4 wrap-anywhere">
                            @if (!empty($design['prefix']))
                                <p class="field-hint mb-3">/{{ $design['prefix'] }}/{{ $sample->live['slug'] }}</p>
                            @else
                                <p class="field-hint mb-3">Field preview only · No separate item page</p>
                            @endif
                            <h3 class="text-2xl font-semibold">{{ $detail['title'] }}</h3>
                            @include('collections.parts',['row'=>$detail])
                        </div>
                    @endif
                    @if ($meta && ($isTrips || ! empty($design['prefix'])))
                        <h3 class="font-semibold">Search and sharing</h3>
                        @include('admin.search-preview', ['address' => \App\Models\Site::current()->primary_host.($isTrips ? '/blog/' : '/'.$design['prefix'].'/').$sample->live['slug']])
                    @endif
                    <p class="field-hint">{{ count($cards) }} of {{ $count }} cards shown. Links open current live destinations.</p>
                    @include('collections.cards',['rows'=>$cards,'heading'=>''])
                @else
                    <p class="field-hint">Publish an item to see a sample here.</p>
                @endif
            </section>
            <section class="card space-y-4">
                <h2 class="text-xl font-semibold">Publishing impact</h2>
                <p>{{ $samples->total() }} published {{ Str::plural('item',$samples->total()) }} · {{ $pages->count() }} live {{ Str::plural('page',$pages->count()) }} using these cards</p>
                @foreach ($pages as $page)
                    <a class="link block wrap-anywhere" href="{{ $page->publicPath() }}">{{ $page->title }}</a>
                @endforeach
                @if (($live['prefix'] ?? null) !== ($design['prefix'] ?? null))
                    <p class="notice">
                        @if (empty($design['prefix']))
                            Publishing removes public item pages at /{{ $live['prefix'] }}/. Existing links will stop working.
                        @elseif (!empty($live['prefix']))
                            /{{ $live['prefix'] }}/ addresses will redirect to /{{ $design['prefix'] }}/.
                        @else
                            Published items will have public pages under /{{ $design['prefix'] }}/.
                        @endif
                    </p>
                @endif
                @if ($pending)
                    <form method="post" action="{{ $write }}">
                        @csrf
                        <input type="hidden" name="revision" value="{{ $revision }}">
                        <input type="hidden" name="sample" value="{{ $sample?->id }}">
                        <button class="button min-h-11" id="publish-layout" name="action" value="publish" @disabled($retry)>Publish saved layout everywhere</button>
                    </form>
                @endif
            </section>
        </aside>
    </div>
    @if ($history->total())
        <h2 class="mt-10 text-xl font-semibold">Layout history</h2>
        @foreach ($history as $entry)
            <form method="post" action="{{ $write }}" class="flex min-h-16 flex-wrap items-center justify-between gap-2 border-b border-border py-2">
                @csrf
                <input type="hidden" name="revision" value="{{ $revision }}">
                <input type="hidden" name="sample" value="{{ $sample?->id }}">
                <input type="hidden" name="version" value="{{ $entry->revision }}">
                <span>Version {{ $entry->revision }} · {{ $entry->published ? 'Published' : 'Draft' }} · {{ $entry->created_at }}</span>
                @if ($entry->revision !== $revision)
                    <button name="action" value="restore" class="button-quiet min-h-11">Load as new draft</button>
                @endif
            </form>
        @endforeach
        {{ $history->links('partials.pagination') }}
    @endif
    @include('admin.collections.bindings')
@endsection
