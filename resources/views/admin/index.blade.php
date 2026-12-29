@extends('layouts.app')

@section('title', 'Edit posts')
@section('private', 'true')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1 class="page-title">Posts</h1>
        <div class="flex items-center gap-3">
            <a href="{{ route('admin.pages.index') }}" class="button-quiet">Pages</a>
            <a href="{{ route('admin.posts.create') }}" class="button">New post</a>
            <form method="POST" action="{{ route('logout') }}">@csrf<button class="button-quiet">Sign out</button></form>
        </div>
    </div>

    @include('admin.status')

    @if ($posts->isEmpty())
        <p class="mt-8 text-muted-foreground">No posts yet.</p>
    @else
        <ul class="mt-8 divide-y divide-border border-y border-border">
            @foreach ($posts as $post)
                <li class="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1 py-3">
                    <a href="{{ route('admin.posts.edit', $post) }}" class="link">{{ $post->title }}</a>
                    <span class="text-sm text-muted-foreground">{{ $post->happened_on->format('M j, Y') }} · {{ $post->isPublished() ? 'Published' : 'Draft' }}</span>
                </li>
            @endforeach
        </ul>
        <div class="mt-6">{{ $posts->links('partials.pagination') }}</div>
        <p class="mt-6 text-sm"><a href="{{ route('admin.refresh') }}" class="link">Refresh all posts</a> after the site’s blocks are redesigned.</p>
    @endif
@endsection
