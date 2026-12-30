@extends('layouts.app')

@php
    $page = $post->isPage();
    $kind = $page ? 'page' : 'post';
    $heading = ($post->exists ? 'Edit ' : 'New ').$kind;
    $menuLinks = $post->exists ? \App\Models\SiteMenu::references($post->id) : [];
    $collectionLinks = $post->exists ? \App\Collections\Catalog::incomingForPost($post->id) : [];
    $blocked = $post->exists && ($menuLinks || $collectionLinks || $incoming->isNotEmpty());
@endphp
@section('title', $heading)
@section('private', 'true')

@php
    $peaksText = old('peaks_text', collect($post->peaks)->map(fn ($peak) => $peak['name'].', '.number_format($peak['elevation']))->implode("\n"));
    $chosen = (array) old('categories', $post->categories);
    $peakError = $errors->first('peaks') ?: $errors->first('peaks.*');
    $categoryError = $errors->first('categories') ?: $errors->first('categories.*');
@endphp

@section('content')
    <div class="{{ $post->exists ? '' : 'mx-auto max-w-2xl' }} wrap-anywhere">
        <p class="flex flex-wrap gap-x-5"><a href="{{ route($page ? 'admin.pages.index' : 'admin.posts.index') }}" class="link">All {{ $kind }}s</a>
            @if ($post->exists)
                <a href="{{ route('admin.analytics.show', $post) }}" class="link">View analytics</a>
            @endif
        </p>
        <h1 class="page-title mt-2">{{ $heading }}</h1>

        @include('admin.status')
        @include('admin.tags', ['sets' => ['summary' => \App\View\Tags::post($post, ['summary']), 'details' => \App\View\Tags::post($post)]])
        @if ($errors->any())
            <p class="notice notice-error mt-6" role="alert">Not saved. {{ $errors->first() }}</p>
        @endif

        @if ($post->exists && $broken)
            <p class="notice notice-error mt-6">Fix these draft links before publishing or publish their destinations first. {{ $broken }}</p>
        @endif
        @if ($post->exists && ! session('status'))
            <p class="mt-3 text-muted-foreground">
                @if (! $post->isPublished()) Private draft. Only editors can see it.
                @elseif ($post->hasUnpublishedChanges()) Draft saved. Review changes before publishing.
                @else Published. Changes you save here stay private until you publish.
                @endif
            </p>
        @endif
        <div class="mt-6 grid items-start gap-8 {{ $post->exists ? 'lg:grid-cols-[minmax(0,1fr)_20rem] lg:gap-12' : '' }}">
            <div class="min-w-0">
                <form id="details-form" method="POST" action="{{ $post->exists ? route($page ? 'admin.pages.update' : 'admin.posts.update', $post) : route($page ? 'admin.pages.store' : 'admin.posts.store') }}" class="space-y-5">
                    @if ($post->exists)
                        <input type="hidden" name="revision" value="{{ old('revision', $post->draft_revision) }}">
                    @endif
                    @csrf
                    @if ($post->exists) @method('PUT') @endif

                    <div>
                        <label for="title" class="field-label">Title</label>
                        <input id="title" name="title" type="text" required maxlength="150" value="{{ old('title', $post->title) }}" class="field" @error('title') aria-invalid="true" aria-describedby="title-error" @enderror>
                        @error('title')<p id="title-error" class="field-error">{{ $message }}</p>@enderror
                        @include('admin.live-value', ['key' => 'title'])
                    </div>

                    @include('admin.components.selector')

                    @if ($page)
                    <div>
                        <label for="page_path" class="field-label">Page address</label>
                        <p id="path-hint" class="field-hint">Use / for the homepage or a path like /about. Previous public addresses redirect when you publish.</p>
                        <input id="page_path" name="page_path" type="text" required maxlength="190" placeholder="/about" value="{{ old('page_path', $post->page_path) }}" class="field" aria-describedby="path-hint" @error('page_path') aria-invalid="true" @enderror>
                        @error('page_path')<p class="field-error">{{ $message }}</p>@enderror
                        @include('admin.live-value', ['key' => 'page_path'])
                    </div>
                    @else
                    <div>
                        <label for="happened_on" class="field-label">Date of the trip</label>
                        <input id="happened_on" name="happened_on" type="date" required value="{{ old('happened_on', $post->happened_on?->toDateString()) }}" class="field max-w-52" @error('happened_on') aria-invalid="true" aria-describedby="happened_on-error" @enderror>
                        @error('happened_on')<p id="happened_on-error" class="field-error">{{ $message }}</p>@enderror
                        @include('admin.live-value', ['key' => 'happened_on'])
                    </div>

                    @endif
                    <div>
                        <label for="summary" class="field-label">Summary</label>
                        <p id="summary-hint" class="field-hint">A sentence or two, shown in lists and link previews.</p>
                        <textarea data-tags="summary" id="summary" name="summary" required maxlength="500" rows="3" class="field" aria-describedby="summary-hint @error('summary') summary-error @enderror" @error('summary') aria-invalid="true" @enderror>{{ old('summary', $post->summary) }}</textarea>
                        @error('summary')<p id="summary-error" class="field-error">{{ $message }}</p>@enderror
                        @include('admin.live-value', ['key' => 'summary'])
                    </div>

                    @unless ($page)
                    @if ($post->exists)
                        @include('admin.trip-cover')
                    @endif
                    <fieldset @if ($categoryError) aria-describedby="categories-error" @endif>
                        <legend class="field-label">Categories</legend>
                        <div class="mt-2 flex flex-wrap gap-x-6 gap-y-3">
                            @foreach (\App\Models\SiteSettings::categories() as $slug => $name)
                                <label class="flex items-center gap-2"><input type="checkbox" name="categories[]" value="{{ $slug }}" class="size-4 accent-primary" @checked(in_array((string) $slug, $chosen, true))> {{ $name }}</label>
                            @endforeach
                        </div>
                        @if ($categoryError)<p id="categories-error" class="field-error">{{ $categoryError }}</p>@endif
                        @include('admin.live-value', ['key' => 'categories'])
                    </fieldset>

                    @if (!$post->exists || $post->collection_values !== null)
                        @php($schema=\App\Collections\TripRecords::trips())
                        @php($fields=\App\Collections\TripRecords::fields($schema))
                        <input type="hidden" name="schema_revision" value="{{ (int) old('schema_revision', $schema->published_revision) }}">
                        @include('admin.collections.inputs', ['fields'=>$fields, 'values'=>$post->collection_values ?? \App\Collections\FieldValues::defaults($fields),'prefix'=>'extra'])
                        <a class="link inline-flex min-h-11 items-center" target="_blank" rel="noopener" href="{{ route('admin.collections.items', collect($fields)->firstWhere('id','peaks')['collection_id']) }}">Manage peaks in Collections ↗</a>
                        @if ($post->exists && $post->isPublished() && $post->collection_values !== $live->collection_values)
                            <p class="field-hint">Changed · Live {{ \App\View\Details::display('collection_values',$live->collection_values) }}</p>
                        @endif
                    @else
                    <div>
                        <label for="peaks_text" class="field-label">Peaks (optional)</label>
                        <p id="peaks-hint" class="field-hint">One on each line, with its elevation in feet: Example Peak, 14,000</p>
                        <textarea id="peaks_text" name="peaks_text" rows="3" class="field" aria-describedby="peaks-hint @if ($peakError) peaks-error @endif" @if ($peakError) aria-invalid="true" @endif>{{ $peaksText }}</textarea>
                        @if ($peakError)<p id="peaks-error" class="field-error">{{ $peakError }}</p>@endif
                        @include('admin.live-value', ['key' => 'peaks'])
                    </div>
                    @endif

                    @endunless
                    @if ($post->exists)@include('admin.search-sharing')@endif
                    <div class="flex flex-wrap gap-3">
                        @if ($post->exists)
                            <button class="button min-h-11" name="next" value="review">Save and review</button>
                            <button class="button-quiet">Save draft</button>
                        @else
                            <button class="button">Continue to the editor</button>
                        @endif
                    </div>
                    @if (! $post->isPage())<input type="hidden" name="complete" value="1">@endif
                </form>

                @if ($post->exists)
                    @if ($post->hasUnpublishedChanges())
                        <details class="mt-6">
                            <summary class="cursor-pointer text-muted-foreground">Discard changes</summary>
                            <form method="POST" action="{{ route('admin.posts.discard', $post) }}" class="mt-3">
                                @csrf
                                <input type="hidden" name="revision" value="{{ $post->draft_revision }}">
                                <p class="mb-3">Return the details and content to the live version. The replaced draft stays in Earlier versions.</p>
                                <button class="button-quiet text-destructive">Discard draft changes</button>
                            </form>
                        </details>
                    @endif
                    @unless ($blocked)
                    @if ($post->isPublished())
                        <form method="POST" action="{{ route('admin.posts.unpublish', $post) }}" class="mt-10 border-t border-border pt-6">@csrf<button class="button-quiet">Move back to drafts</button></form>
                    @endif
                    <details class="mt-6">
                        <summary class="cursor-pointer text-muted-foreground">Delete this {{ $kind }}</summary>
                        <form method="POST" action="{{ route('admin.posts.destroy', $post) }}" class="mt-3">
                            @csrf @method('DELETE')
                            <p class="mb-3">This can’t be undone. To hide it instead, move it back to drafts.</p>
                            <button class="button-quiet text-destructive">Delete permanently</button>
                        </form>
                    </details>
                    @endunless
                @endif
            </div>
            @if ($post->exists)
                <aside class="min-w-0 space-y-6 lg:col-start-2 lg:row-start-1">
                    <section class="card" aria-labelledby="story">
                        <h2 id="story" class="text-lg font-semibold">{{ $post->isPublished() ? 'Published' : 'Private draft' }}</h2>
                        <p class="mt-1 text-muted-foreground">{{ $live->publicPath() }}</p>
                        <div class="mt-3 flex flex-wrap items-center gap-3">
                            <a href="{{ route('admin.posts.editor', $post) }}" class="button-quiet">Open the editor</a>
                            <a href="{{ $live->publicPath().'?draft=1' }}" class="link">Preview draft</a>
                            @if ($post->isPublished())
                                <a href="{{ $live->publicPath() }}" class="link">View live</a>
                            @endif
                        </div>
                        <details class="mt-4 text-sm">
                            <summary class="cursor-pointer">Markdown link</summary>
                            <code>[{{ $post->title }}](page:{{ $post->id }})</code>
                        </details>
                        @if ($aliases)
                            <details class="mt-2">
                                <summary class="cursor-pointer">Previous addresses ({{ count($aliases) }})</summary>
                                <p class="field-hint">These addresses redirect here whenever the page is published.</p>
                                <ul class="mt-2 break-all">
                                    @foreach ($aliases as $alias)
                                        <li><code>{{ $alias }}</code></li>
                                    @endforeach
                                </ul>
                            </details>
                        @endif
                    </section>
                    @if ($blocked)
                        <section class="notice mt-6">
                            <h2 class="font-semibold">Linked from published content</h2>
                            <p>Remove these links and publish the changes before unpublishing or deleting this {{ $kind }}.</p>
                            <ul class="mt-2 space-y-1">
                                @foreach ($menuLinks as $group)
                                    <li><a class="link" href="{{ route('admin.menus.index') }}#{{ $group }}">{{ ucfirst($group) }} menu</a></li>
                                @endforeach
                                @foreach ($collectionLinks as $url => $name)
                                    <li><a class="link" href="{{ $url }}">{{ $name }}</a> · Collection item</li>
                                @endforeach
                                @foreach ($incoming as $source)
                                    <li><a class="link" href="{{ route('admin.posts.editor', $source) }}">{{ $source->title }}</a> · <a class="link" href="{{ $source->publicPath() }}">View live</a></li>
                                @endforeach
                            </ul>
                        </section>
                    @endif
                    @if ($versions->isNotEmpty())
                        <section class="mt-6 border-t border-border pt-5" aria-labelledby="versions">
                            <h2 id="versions" class="text-xl font-semibold tracking-tight">Earlier versions</h2>
                            <ul class="mt-3 divide-y divide-border">
                                @foreach ($versions as $version)
                                    <li class="flex flex-wrap justify-between gap-x-6 py-2">
                                        <a href="{{ route('admin.posts.versions.show', [$post, $version]) }}" class="link">{{ $version->created_at->format('M j, Y, g:i a') }} UTC</a>
                                        <span class="text-sm text-muted-foreground">{{ $version->published ? 'Published' : 'Replaced draft' }}{{ $version->user ? ' · '.$version->user->name : '' }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endif

                </aside>
            @endif
        </div>
    </div>
    <script @cspNonce>
        for (const undo of document.querySelectorAll('[data-undo]')) {
            undo.hidden = false;
            undo.addEventListener('click', () => {
                const key = undo.dataset.undo;
                const value = JSON.parse(undo.dataset.live);
                if (key === 'categories') {
                    for (const input of undo.form.querySelectorAll('[name="categories[]"]')) {
                        input.checked = value.includes(input.value);
                    }
                } else {
                    const input = undo.form.elements.namedItem(key === 'peaks' ? 'peaks_text' : key);
                    input.value = value ?? '';
                    if (key === 'template_id') input.dispatchEvent(new Event('change'));
                    input.dispatchEvent(new Event('input', { bubbles: true }));
                    input.focus();
                }
            });
        }
    </script>
@endsection
