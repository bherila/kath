@extends('layouts.app')

@section('title', $post->title)
@section('description', $post->summary)
@section('og_type', 'article')
@if (! $post->isPublished())
    @section('private', 'true')
@endif

@section('content')
    <article class="mx-auto max-w-3xl">
        @if (! $post->isPublished())
            <p class="notice mb-6">This is a draft. Only editors can see it. <a href="{{ route('admin.posts.edit', $post) }}" class="link">Edit it</a></p>
        @endif

        <p class="text-muted-foreground"><time datetime="{{ $post->happened_on->toDateString() }}">{{ $post->happened_on->format('F j, Y') }}</time></p>
        <h1 class="page-title mt-1">{{ $post->title }}</h1>
        <p class="lead">{{ $post->summary }}</p>
        @include('partials.categories')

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
    </article>
@endsection
