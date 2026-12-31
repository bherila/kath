@extends('layouts.app')

@section('title', $post->title)
@section('og_type', $post->isPage() ? 'website' : 'article')
@if ($viewing !== 'published')
    @section('private', 'true')
@endif

@php
    $body = \App\View\Tags::inHtml($post, \App\Blocks\PageLinks::resolve($html));
    $blocks = match ($viewing) {
        'version' => $version->blocks,
        'draft' => $post->draft ?? [],
        default => null,
    };
    $rendered = \App\Layouts\Layout::render($post, \App\Blocks\CollectionLists::render($post, \App\Blocks\TripLists::render($post, $body, $blocks), $blocks), $blocks);
@endphp

@if (str_contains($rendered, 'block-gallery'))
    @push('scripts')
        @vite('resources/js/gallery.ts')
    @endpush
@endif

@if (str_contains($rendered, 'data-track='))
    @push('scripts')
        @vite('resources/js/track/main.ts')
    @endpush
@endif

@section('content')
    <article @if ($viewing === 'published' && auth()->guest()) data-offline-public @endif>
        <header class="mx-auto max-w-3xl">
        @if ($viewing === 'draft')
            <div class="notice mb-6 wrap-anywhere">
                <p>This is a draft. Only editors can see it.</p>
                <p class="mt-1">Address on publication <code>{{ $post->publicPath() }}</code></p>
                <div class="mt-2 flex flex-wrap gap-4">
                    <a href="{{ route('admin.posts.editor', $post) }}" class="link">Keep editing</a>
                    <a href="{{ route('admin.posts.review', $post) }}" class="link">Review changes</a>
                </div>
            </div>
        @elseif ($viewing === 'version')
            @include('admin.restore')
        @endif

        @unless ($post->isPage())
        <p class="text-muted-foreground"><time datetime="{{ $post->happened_on->toDateString() }}">{{ $post->happened_on->format('F j, Y') }}</time></p>
        @endunless
        <h1 class="page-title mt-1">{{ $post->title }}</h1>
        <p class="lead">{{ $post->summaryText() }}</p>
        @unless ($post->isPage())
        @include('partials.categories')
        @endunless

        @php $tripPeaks=\App\Collections\TripRecords::peaks($post, $viewing !== 'published'); @endphp
        @if ($tripPeaks)
            <section class="mt-8" aria-labelledby="peaks">
                <h2 id="peaks" class="text-xl font-semibold tracking-tight">{{ count($tripPeaks) === 1 ? 'Peak' : 'Peaks' }}</h2>
                <ul class="mt-2">
                    @foreach ($tripPeaks as $peak)
                        <li>{{ $peak['name'] }}, {{ number_format($peak['elevation']) }} ft</li>
                    @endforeach
                </ul>
            </section>
        @endif
        </header>

        {{-- Cleaned by App\Blocks\BlockHtml when it was saved. --}}
        <div class="mt-10">{!! $rendered !!}</div>
    </article>
    @if ($viewing === 'published')
        @push('scripts')
            @vite('resources/js/offline/reader.ts')
        @endpush
        <div class="mx-auto mt-10 flex max-w-3xl flex-wrap items-center gap-4 border-t border-border pt-6">
            <button id="save-article" class="button-quiet" hidden>Save for offline reading</button>
            <a class="link" href="/offline.html">Offline library</a>
            <span role="status" id="reader-status" class="text-sm"></span>
        </div>
    @endif
@endsection
