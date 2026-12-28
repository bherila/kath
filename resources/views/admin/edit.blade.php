@extends('layouts.app')

@section('title', $post->exists ? 'Edit post' : 'New post')
@section('private', 'true')

@php
    $peaksText = old('peaks_text', collect($post->peaks)->map(fn ($peak) => $peak['name'].', '.number_format($peak['elevation']))->implode("\n"));
    $chosen = (array) old('categories', $post->categories);
    $peakError = $errors->first('peaks') ?: $errors->first('peaks.*');
    $categoryError = $errors->first('categories') ?: $errors->first('categories.*');
@endphp

@section('content')
    <div class="mx-auto max-w-2xl">
        <p><a href="{{ route('admin.posts.index') }}" class="link">All posts</a></p>
        <h1 class="page-title mt-2">{{ $post->exists ? 'Edit post' : 'New post' }}</h1>

        @include('admin.status')
        @if ($errors->any())
            <p class="notice notice-error mt-6" role="alert">Not saved. Check the fields marked below.</p>
        @endif

        <form method="POST" action="{{ $post->exists ? route('admin.posts.update', $post) : route('admin.posts.store') }}" class="mt-8 space-y-6">
            @csrf
            @if ($post->exists) @method('PUT') @endif

            <div>
                <label for="title" class="field-label">Title</label>
                <input id="title" name="title" type="text" required maxlength="150" value="{{ old('title', $post->title) }}" class="field" @error('title') aria-invalid="true" aria-describedby="title-error" @enderror>
                @error('title')<p id="title-error" class="field-error">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="happened_on" class="field-label">Date of the trip</label>
                <input id="happened_on" name="happened_on" type="date" required value="{{ old('happened_on', $post->happened_on?->toDateString()) }}" class="field max-w-52" @error('happened_on') aria-invalid="true" aria-describedby="happened_on-error" @enderror>
                @error('happened_on')<p id="happened_on-error" class="field-error">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="summary" class="field-label">Summary</label>
                <p id="summary-hint" class="field-hint">A sentence or two, shown in lists and link previews.</p>
                <textarea id="summary" name="summary" required maxlength="500" rows="3" class="field" aria-describedby="summary-hint @error('summary') summary-error @enderror" @error('summary') aria-invalid="true" @enderror>{{ old('summary', $post->summary) }}</textarea>
                @error('summary')<p id="summary-error" class="field-error">{{ $message }}</p>@enderror
            </div>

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

            <button class="button">{{ $post->exists ? 'Save changes' : 'Save draft' }}</button>
        </form>

        @if ($post->exists)
            <div class="mt-10 flex flex-wrap items-center gap-3 border-t border-border pt-6">
                @if ($post->isPublished())
                    <form method="POST" action="{{ route('admin.posts.unpublish', $post) }}">@csrf<button class="button-quiet">Move back to drafts</button></form>
                @else
                    <form method="POST" action="{{ route('admin.posts.publish', $post) }}">@csrf<button class="button">Publish</button></form>
                @endif
                <a href="{{ route('blog.show', $post) }}" class="link">{{ $post->isPublished() ? 'View post' : 'Preview' }}</a>
            </div>
            <details class="mt-6">
                <summary class="cursor-pointer text-muted-foreground">Delete this post</summary>
                <form method="POST" action="{{ route('admin.posts.destroy', $post) }}" class="mt-3">
                    @csrf @method('DELETE')
                    <p class="mb-3">This can’t be undone. To hide a post instead, move it back to drafts.</p>
                    <button class="button-quiet text-destructive">Delete permanently</button>
                </form>
            </details>
        @endif
    </div>
@endsection
