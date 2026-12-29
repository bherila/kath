@extends('layouts.app')

@section('title', $post->title)
@section('description', $post->summary)
@section('og_type', $post->isPage() ? 'website' : 'article')
@if ($viewing !== 'published')
    @section('private', 'true')
@endif

@if (str_contains($html, 'data-track='))
    @push('scripts')
        @vite('resources/js/track/main.ts')
    @endpush
@endif

@section('content')
    <article>
        <header class="mx-auto max-w-3xl">
        @if ($viewing === 'draft')
            <p class="notice mb-6">This is a draft. Only editors can see it. <a href="{{ route('admin.posts.editor', $post) }}" class="link">Keep editing</a></p>
        @elseif ($viewing === 'version')
            <div class="notice mb-6 flex flex-wrap items-center justify-between gap-3">
                <p>The version from {{ $version->created_at->format('F j, Y, g:i a') }} UTC. Only editors can see this page.</p>
                <form method="POST" action="{{ route('admin.posts.versions.restore', [$post, $version]) }}">@csrf<button class="button">Use this version</button></form>
            </div>
        @endif

        @unless ($post->isPage())
        <p class="text-muted-foreground"><time datetime="{{ $post->happened_on->toDateString() }}">{{ $post->happened_on->format('F j, Y') }}</time></p>
        @endunless
        <h1 class="page-title mt-1">{{ $post->title }}</h1>
        <p class="lead">{{ $post->summary }}</p>
        @unless ($post->isPage())
        @include('partials.categories')
        @endunless

        @if ($post->peaks !== [])
            <section class="mt-8" aria-labelledby="peaks">
                <h2 id="peaks" class="text-xl font-semibold tracking-tight">{{ count($post->peaks) === 1 ? 'Peak' : 'Peaks' }}</h2>
                <ul class="mt-2">
                    @foreach ($post->peaks as $peak)
                        <li>{{ $peak['name'] }}, {{ number_format($peak['elevation']) }} ft</li>
                    @endforeach
                </ul>
            </section>
        @endif
        </header>

        {{-- Cleaned by App\Blocks\BlockHtml when it was saved. --}}
        @php
            $body = \App\Blocks\PageLinks::resolve($html);
            $blocks = match ($viewing) {
                'version' => $version->blocks,
                'draft' => $post->draft ?? [],
                default => null,
            };
        @endphp
        <div class="mt-10">{!! \App\Blocks\TripLists::render($post, $body, $blocks) !!}</div>
    </article>
@endsection
