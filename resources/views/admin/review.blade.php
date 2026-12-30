@extends('layouts.app')
@section('title', 'Review changes')
@section('private', 'true')

@section('content')
    @php
        $previous = $post->isPublished() ? $post->details() : [];
        $next = $draft->details();
        $blocks = $post->draft ?? [];
        $moved = $post->isPublished() && $post->page_path !== $draft->page_path;
    @endphp
    <div class="mx-auto max-w-4xl wrap-anywhere">
        <a class="link" href="{{ route('admin.posts.edit', $post) }}">Details</a>
        <div class="mt-3 flex flex-wrap items-center justify-between gap-4">
            <h1 class="page-title">Review changes</h1>
            <form method="POST" action="{{ route('admin.posts.publish', $post) }}" class="flex items-center gap-4">
                @csrf
                <input type="hidden" name="revision" value="{{ $post->draft_revision }}">
                <a href="{{ route($post->isPage() ? 'admin.pages.index' : 'admin.posts.index') }}" class="link">Keep draft</a>
                <button class="button min-h-11" @disabled($addressProblem || $broken)>Publish</button>
            </form>
        </div>
        @include('admin.status')
        <p class="mt-4 text-muted-foreground">Only editors can see this draft. Publishing updates the details and content together.</p>
        <div class="mt-6 hidden grid-cols-[9rem_1fr_1fr] gap-4 border-b border-border py-3 font-semibold sm:grid" aria-hidden="true">
            <span>Field</span><span>Live</span><span>New</span>
        </div>
        <dl class="mt-4 divide-y divide-border border-y border-border sm:mt-0 sm:border-t-0">
            @foreach (\App\View\Details::LABELS as $key => $label)
                @continue(!array_key_exists($key, $next) || ($previous[$key] ?? null) === $next[$key])
                <div class="grid gap-2 py-4 sm:grid-cols-[9rem_1fr_1fr] sm:gap-4">
                    <dt class="font-semibold">{{ $key === 'cover' && $post->isPage() ? 'Share image' : $label }}</dt>
                    @if ($key === 'cover')
                        <dd><span class="sm:sr-only">Live </span>@include('admin.cover-value', ['cover' => $previous[$key] ?? null, 'crop' => ! $post->isPage()])</dd>
                        <dd><span class="sm:sr-only">New </span>@include('admin.cover-value', ['cover' => $next[$key], 'crop' => ! $post->isPage()])</dd>
                    @else
                        <dd class="whitespace-pre-line text-muted-foreground"><span class="mr-2 font-semibold sm:sr-only">Live</span>{{ isset($previous[$key]) ? (\App\View\Details::display($key, $previous[$key]) ?: 'None') : '—' }}</dd>
                        <dd class="whitespace-pre-line"><span class="mr-2 font-semibold sm:sr-only">New</span>{{ \App\View\Details::display($key, $next[$key]) ?: 'None' }}</dd>
                    @endif
                </div>
            @endforeach
            <div class="grid gap-2 py-4 sm:grid-cols-[9rem_1fr_1fr] sm:gap-4">
                <dt class="font-semibold">Content</dt>
                <dd class="text-muted-foreground">
                    <span class="mr-2 font-semibold sm:sr-only">Live</span>
                    @if ($post->isPublished())
                        {{ count($liveBlocks) }} {{ Str::plural('block', count($liveBlocks)) }}
                        <a class="link ml-1" href="{{ $post->publicPath() }}">View live</a>
                    @else
                        Not published
                    @endif
                </dd>
                <dd>
                    <span class="mr-2 font-semibold sm:sr-only">New</span>
                    {{ count($blocks) }} {{ Str::plural('block', count($blocks)) }}
                    <span class="field-hint">({{ \App\View\Details::blockChanges($liveBlocks, $blocks) }})</span>
                    <a class="link ml-1" href="{{ $post->publicPath().'?draft=1' }}">Preview</a>
                </dd>
            </div>
        </dl>
        <div class="mt-6 grid gap-6 sm:grid-cols-2">
            @if ($moved)
                <section>
                    <h2 class="text-xl font-semibold">Also updates</h2>
                    <p class="mt-2">
                        @if ($post->page_path === '/')
                            The homepage will show the latest posts again.
                        @else
                            <code>{{ $post->page_path }}</code> will redirect to <code>{{ $draft->page_path }}</code>.
                        @endif
                    </p>
                    @if ($incoming->isNotEmpty())
                        <p class="mt-2">Links follow this page from</p>
                        <ul>@foreach ($incoming as $source)
                            <li><a class="link" href="{{ route('admin.posts.edit', $source) }}">{{ $source->title }}</a></li>
                        @endforeach</ul>
                    @endif
                </section>
            @endif
            <section class="card">
                <h2 class="text-xl font-semibold">Checks</h2>
                @if ($post->isPage())
                    <p class="mt-2 {{ $addressProblem ? 'text-destructive' : '' }}">{{ $addressProblem ?? 'Address available' }}</p>
                @endif
                <p class="mt-2 {{ $broken ? 'text-destructive' : '' }}">{{ $broken ? 'Fix these links before publishing. '.$broken : 'No broken page links' }}</p>
                @if ($broken)<a class="link" href="{{ route('admin.posts.editor', $post) }}">Edit content</a>@endif
                @if ($addressProblem)<a class="link" href="{{ route('admin.posts.edit', $post) }}">Choose a different address</a>@endif
                @if ($empty = \App\View\Tags::empty($draft->setAttribute('draft', $blocks)))
                    <p class="mt-2">Empty fields · {{ implode(', ', $empty) }}. Readers see nothing in their place.</p>
                @endif
                <p class="field-hint mt-2">Publish checks the saved revision, links and content again.</p>
            </section>
        </div>
    </div>
@endsection
