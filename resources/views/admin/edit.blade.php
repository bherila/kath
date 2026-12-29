@extends('layouts.app')

@php
    $page = $post->isPage();
    $kind = $page ? 'page' : 'post';
    $heading = ($post->exists ? 'Edit ' : 'New ').$kind;
    $blocked = $post->exists && $incoming->isNotEmpty();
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
    <div class="mx-auto max-w-2xl">
        <p><a href="{{ route($page ? 'admin.pages.index' : 'admin.posts.index') }}" class="link">All {{ $kind }}s</a></p>
        <h1 class="page-title mt-2">{{ $heading }}</h1>

        @include('admin.status')
        @error('links')
            <p class="notice notice-error mt-6" role="alert">{{ $message }}</p>
        @enderror
        @if ($errors->any() && ! $errors->has('links'))
            <p class="notice notice-error mt-6" role="alert">Not saved. Check the fields marked below.</p>
        @endif

        @if ($post->exists)
            @if ($blocked)
                <section class="notice mt-6">
                    <h2 class="font-semibold">Linked from published content</h2>
                    <p>Remove these links and publish the changes before unpublishing or deleting this {{ $kind }}.</p>
                    <ul class="mt-2 space-y-1">
                        @foreach ($incoming as $source)
                            <li><a class="link" href="{{ route('admin.posts.editor', $source) }}">{{ $source->title }}</a> · <a class="link" href="{{ $source->publicPath() }}">View live</a></li>
                        @endforeach
                    </ul>
                </section>
            @endif
            @if ($broken)
                <p class="notice notice-error mt-6">Fix these draft links before publishing or publish their destinations first. {{ $broken }}</p>
            @endif
            <section class="card mt-6" aria-labelledby="story">
                <h2 id="story" class="text-xl font-semibold tracking-tight">{{ $post->publicPath() }}</h2>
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
                <p class="field-hint">Markdown link <code>[{{ $post->title }}](page:{{ $post->id }})</code></p>
                <p class="mt-1 text-muted-foreground">
                    @if (! $post->isPublished()) This {{ $kind }} is a draft. Readers can’t see it.
                    @elseif ($post->hasUnpublishedChanges()) The draft has changes that readers can’t see yet.
                    @else Published. Readers see the latest draft.
                    @endif
                </p>
                <div class="mt-4 flex flex-wrap items-center gap-3">
                    <a href="{{ route('admin.posts.editor', $post) }}" class="button">Open the editor</a>
                    @if (! $post->isPublished() || $post->hasUnpublishedChanges())
                        <form method="POST" action="{{ route('admin.posts.publish', $post) }}">@csrf<button class="button-quiet">{{ $post->isPublished() ? 'Publish changes' : 'Publish' }}</button></form>
                        <a href="{{ $post->publicPath().'?draft=1' }}" class="link">Preview draft</a>
                    @endif
                    @if ($post->isPublished())
                        <a href="{{ $post->publicPath() }}" class="link">View {{ $kind }}</a>
                    @endif
                </div>
            </section>
        @endif

        <form method="POST" action="{{ $post->exists ? route($page ? 'admin.pages.update' : 'admin.posts.update', $post) : route($page ? 'admin.pages.store' : 'admin.posts.store') }}" class="mt-8 space-y-6">
            @if ($post->exists)
                <h2 class="text-xl font-semibold tracking-tight">Details</h2>
                @if ($post->isPublished())<p class="field-hint">Readers see changes to these as soon as you save.</p>@endif
            @endif
            @csrf
            @if ($post->exists) @method('PUT') @endif

            <div>
                <label for="title" class="field-label">Title</label>
                <input id="title" name="title" type="text" required maxlength="150" value="{{ old('title', $post->title) }}" class="field" @error('title') aria-invalid="true" aria-describedby="title-error" @enderror>
                @error('title')<p id="title-error" class="field-error">{{ $message }}</p>@enderror
            </div>

            @if ($page)
            <div>
                <label for="page_path" class="field-label">Page address</label>
                <p id="path-hint" class="field-hint">Use / for the homepage or a path like /about. Links inserted with the editor follow changes. Previously published addresses redirect here while this page is live. The homepage always stays at /.</p>
                <input id="page_path" name="page_path" type="text" required maxlength="190" placeholder="/about" value="{{ old('page_path', $post->page_path) }}" class="field" aria-describedby="path-hint" @error('page_path') aria-invalid="true" @enderror>
                @error('page_path')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            @else
            <div>
                <label for="happened_on" class="field-label">Date of the trip</label>
                <input id="happened_on" name="happened_on" type="date" required value="{{ old('happened_on', $post->happened_on?->toDateString()) }}" class="field max-w-52" @error('happened_on') aria-invalid="true" aria-describedby="happened_on-error" @enderror>
                @error('happened_on')<p id="happened_on-error" class="field-error">{{ $message }}</p>@enderror
            </div>

            @endif
            <div>
                <label for="summary" class="field-label">Summary</label>
                <p id="summary-hint" class="field-hint">A sentence or two, shown in lists and link previews.</p>
                <textarea id="summary" name="summary" required maxlength="500" rows="3" class="field" aria-describedby="summary-hint @error('summary') summary-error @enderror" @error('summary') aria-invalid="true" @enderror>{{ old('summary', $post->summary) }}</textarea>
                @error('summary')<p id="summary-error" class="field-error">{{ $message }}</p>@enderror
            </div>

            @unless ($page)
            <fieldset @if ($categoryError) aria-describedby="categories-error" @endif>
                <legend class="field-label">Categories</legend>
                <div class="mt-2 flex flex-wrap gap-x-6 gap-y-3">
                    @foreach (config('site.categories') as $slug => $name)
                        <label class="flex items-center gap-2"><input type="checkbox" name="categories[]" value="{{ $slug }}" class="size-4 accent-primary" @checked(in_array((string) $slug, $chosen, true))> {{ $name }}</label>
                    @endforeach
                </div>
                @if ($categoryError)<p id="categories-error" class="field-error">{{ $categoryError }}</p>@endif
            </fieldset>

            <div>
                <label for="peaks_text" class="field-label">Peaks (optional)</label>
                <p id="peaks-hint" class="field-hint">One on each line, with its elevation in feet: Example Peak, 14,000</p>
                <textarea id="peaks_text" name="peaks_text" rows="3" class="field" aria-describedby="peaks-hint @if ($peakError) peaks-error @endif" @if ($peakError) aria-invalid="true" @endif>{{ $peaksText }}</textarea>
                @if ($peakError)<p id="peaks-error" class="field-error">{{ $peakError }}</p>@endif
            </div>

            @endunless
            <button class="button">{{ $post->exists ? 'Save details' : 'Continue to the editor' }}</button>
        </form>

        @if ($post->exists)
            @if ($versions->isNotEmpty())
                <section class="mt-10 border-t border-border pt-6" aria-labelledby="versions">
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
@endsection
