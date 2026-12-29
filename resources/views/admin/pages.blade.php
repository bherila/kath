@extends('layouts.app')

@section('title', 'Pages')
@section('private', 'true')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1 class="page-title">Pages</h1>
        <div class="flex items-center gap-3">
            <a href="{{ route('admin.posts.index') }}" class="button-quiet">Posts</a>
            <a href="{{ route('admin.pages.create') }}" class="button">New page</a>
        </div>
    </div>
    @include('admin.status')
    <p class="lead">Give each page an address and link to it from any text block.</p>
    <ul class="mt-8 divide-y divide-border border-y border-border">
        @unless ($pages->contains('page_path', '/'))
            <li class="flex flex-wrap items-center justify-between gap-4 py-5">
                <div><h2 class="font-semibold">Homepage</h2><p class="field-hint">Showing the latest posts</p></div>
                <a class="button-quiet" href="{{ route('admin.pages.create', ['home' => 1]) }}">Create homepage</a>
            </li>
        @endunless
        @foreach ($pages as $page)
            <li class="flex flex-wrap items-center justify-between gap-4 py-5">
                <div class="min-w-0 break-words">
                    <a class="link font-semibold" href="{{ route('admin.posts.edit', $page) }}">{{ $page->title }}</a>
                    <p class="field-hint">{{ $page->page_path }} · {{ $page->isPublished() ? 'Published' : 'Draft' }} · Linked from {{ $page->incoming_count }} {{ Str::plural('entry', $page->incoming_count) }}</p>
                </div>
                <a class="button-quiet" href="{{ route('admin.posts.editor', $page) }}">Edit content</a>
            </li>
        @endforeach
    </ul>
@endsection
