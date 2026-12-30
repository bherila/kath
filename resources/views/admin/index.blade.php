@extends('layouts.app')

@php
    $kind = $pages ? 'page' : 'post';
    $plural = $kind.'s';
    $index = 'admin.'.$plural.'.index';
    $filters = ['all' => 'All', 'drafts' => 'Drafts', 'changes' => 'Unpublished changes'];
@endphp

@section('title', ucfirst($plural))
@section('private', 'true')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1 class="page-title">{{ ucfirst($plural) }}</h1>
        <a href="{{ route('admin.'.$plural.'.create') }}" class="button inline-flex min-h-11 items-center">New {{ $kind }}</a>
    </div>
    @include('admin.status')
    <div class="mt-4 flex flex-wrap items-center gap-3 text-sm" id="offline-controls" hidden>
        <button type="button" class="button-quiet" id="offline-toggle">Enable offline editing</button>
        <a href="/offline-editor.html" class="link" id="offline-link" hidden>Open offline editor</a>
        <span id="sync-status" role="status"></span>
    </div>

    <form method="GET" action="{{ route($index) }}" role="search" aria-label="Search {{ $plural }}"
          class="mt-4 flex flex-wrap items-end gap-2 sm:mt-6">
        <div class="hidden flex-wrap gap-2 sm:flex" role="group" aria-label="Show">
            @foreach ($filters as $value => $label)
                <a href="{{ route($index, ['filter' => $value, 'q' => $search]) }}"
                   class="{{ $filter === $value ? 'button' : 'button-quiet' }} inline-flex min-h-11 items-center"
                   @if ($filter === $value) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
        </div>
        <label class="field-label w-full sm:hidden">Show
            <select name="filter" class="field min-h-11 font-normal">
                @foreach ($filters as $value => $label)
                    <option value="{{ $value }}" @selected($filter === $value)>{{ $value === 'all' ? 'All '.$plural : $label }}</option>
                @endforeach
            </select>
        </label>
        <div class="flex w-full min-w-0 items-center gap-2 sm:ml-auto sm:w-auto">
            <label for="search" class="sr-only text-sm text-muted-foreground sm:not-sr-only">Search</label>
            <input id="search" type="search" name="q" value="{{ $search }}" maxlength="200" placeholder="Title or address"
                   class="field mt-0 min-h-11 min-w-0 flex-1 sm:w-56 sm:flex-none">
            <button class="button-quiet inline-flex min-h-11 items-center justify-center px-3">
                <span class="sm:hidden">Apply</span>
                <span class="hidden sm:inline"><span class="sr-only">Search {{ $plural }}</span></span>
                <svg class="hidden size-5 sm:block" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/>
                </svg>
            </button>
        </div>
    </form>
    @if ($filtered)
        <p class="mt-3 flex flex-wrap items-center gap-x-4 text-sm text-muted-foreground">
            {{ $entries->total() }} {{ Str::plural('result', $entries->total()) }}
            <a href="{{ route($index) }}" class="link">Clear filters</a>
        </p>
    @endif

    <ul class="mt-4 divide-y divide-border border-y border-border">
        @if ($offerHome)
            <li class="flex flex-wrap items-center justify-between gap-4 py-3">
                <div><h2 class="font-semibold">Homepage</h2><p class="field-hint">Showing the latest posts</p></div>
                <a class="button-quiet" href="{{ route('admin.pages.create', ['home' => 1]) }}">Create homepage</a>
            </li>
        @endif
        @forelse ($entries as $entry)
            <li class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-2 gap-y-2 py-3 sm:grid-cols-[minmax(0,1fr)_auto_auto] sm:gap-x-4 sm:gap-y-1">
                <a class="link col-span-2 min-w-0 justify-self-start font-semibold wrap-anywhere sm:col-span-1"
                   href="{{ route('admin.posts.edit', $entry) }}">{{ $entry->title }}</a>
                <span class="field-hint col-start-1 row-start-2 min-w-0 wrap-anywhere">
                    @if ($pages)
                        {{ $entry->page_path }} · Linked from {{ $entry->incoming_count }} {{ Str::plural('entry', $entry->incoming_count) }}
                    @else
                        {{ $entry->happened_on->format('M j, Y') }}
                        @if ($entry->categoryNames())
                            <span class="hidden sm:inline"> · {{ implode(', ', $entry->categoryNames()) }}</span>
                        @endif
                    @endif
                    <a class="link ml-2 inline-block py-1" href="{{ route('admin.analytics.show', $entry) }}">Analytics<span class="sr-only"> for {{ $entry->title }}</span></a>
                </span>
                @php
                    [$status, $colors] = match (true) {
                        ! $entry->isPublished() => ['Draft', 'bg-muted text-muted-foreground'],
                        $entry->hasUnpublishedChanges() => ['Unpublished changes', 'bg-[#fbeccb] text-[#6b4a06] dark:bg-amber-950 dark:text-amber-200'],
                        default => ['Published', 'bg-[#dcebe5] text-primary dark:bg-emerald-950 dark:text-emerald-200'],
                    };
                @endphp
                <span class="col-start-2 row-start-2 rounded-full px-3 py-1 text-sm sm:row-span-2 sm:row-start-1 {{ $colors }}">{{ $status }}</span>
                <a class="button-quiet col-start-3 row-span-2 row-start-1 hidden min-h-11 items-center sm:inline-flex"
                   href="{{ route('admin.posts.editor', $entry) }}">Edit<span class="sr-only"> content of {{ $entry->title }}</span></a>
            </li>
        @empty
            <li class="py-6 text-muted-foreground">{{ $filtered ? 'No matching '.$plural.'.' : 'No '.$plural.' yet.' }}</li>
        @endforelse
    </ul>
    @if ($entries->hasPages())
        <div class="mt-6">
            {{ $entries->links('partials.pagination', ['previousLabel' => $pages ? 'Previous pages' : 'Newer posts', 'nextLabel' => $pages ? 'Next pages' : 'Older posts']) }}
        </div>
    @endif
    @if (! $pages && ! $entries->isEmpty())
        <p class="mt-6 text-sm"><a href="{{ route('admin.refresh') }}" class="link">Refresh all posts</a></p>
    @endif
@endsection
