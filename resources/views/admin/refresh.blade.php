@extends('layouts.app')

@section('title', 'Refresh all posts')
@section('private', 'true')

@section('content')
    <p><a href="{{ route('admin.posts.index') }}" class="link">All posts</a></p>
    <h1 class="page-title mt-2">Refresh all posts</h1>
    <p class="lead">Use this after the site’s blocks have been redesigned. It applies the new design to every post. Your words, photos and unpublished changes stay as they are.</p>

    <button type="button" id="refresh" class="button mt-6" disabled>Refresh all posts</button>
    <p id="refresh-status" role="status" class="mt-4"></p>
    <ul id="refresh-problems" class="mt-2 list-disc pl-6"></ul>
    <noscript><p>This page needs JavaScript.</p></noscript>

    <script type="application/json" id="refresh-posts">{!! json_encode(
        $posts->map(fn ($post) => ['title' => $post->title, 'url' => route('admin.posts.html', $post, false)]),
        JSON_HEX_TAG | JSON_THROW_ON_ERROR,
    ) !!}</script>
    @vite('resources/js/editor/refresh.ts')
@endsection
