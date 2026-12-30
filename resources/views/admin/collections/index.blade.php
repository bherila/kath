@extends('layouts.app')
@section('private','true')
@section('title','Collections')
@section('content')
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="page-title">Collections</h1>
            <p class="lead">Lists of things you can reuse on any page.</p>
        </div>
        <details class="w-full max-w-sm" @if($errors->any()) open @endif>
            <summary class="button min-h-11 cursor-pointer">New collection</summary>
            <form method="post" action="{{ route('admin.collections.store') }}" class="card mt-3 space-y-3">
                @csrf
                <label class="field-label block">Collection name
                    <input class="field" name="name" required maxlength="100" value="{{ \App\Collections\Choices::scalar(old('name')) }}" placeholder="Huts">
                </label>
                @if ($errors->any())<p role="alert" class="field-error">{{ $errors->first() }}</p>@endif
                <button class="button min-h-11">Create collection</button>
            </form>
        </details>
    </div>
    @include('admin.status')
    <ul class="mt-8 divide-y divide-border border-y border-border">
        @forelse ($collections as $collection)
            <li class="flex flex-wrap items-center gap-x-5 gap-y-2 py-5">
                <div class="min-w-40 flex-1 wrap-anywhere">
                    <h2 class="text-lg font-semibold">{{ $collection->draft['name'] }}</h2>
                    <p class="field-hint">{{ $collection->items_count }} {{ Str::plural('item',$collection->items_count) }} · {{ $collection->status() }}</p>
                </div>
                @if ($collection->archived_at)
                    <a class="link inline-flex min-h-11 items-center" href="{{ route('admin.collections.review',$collection) }}">View history</a>
                @else
                    <a class="link inline-flex min-h-11 items-center" href="{{ route('admin.collections.fields',$collection) }}">Fields</a>
                    <a class="button-quiet min-h-11" href="{{ route('admin.collections.items',$collection) }}">Items</a>
                @endif
            </li>
        @empty
            <li class="py-10 text-muted-foreground">Create a collection, define its fields, then add your first item.</li>
        @endforelse
    </ul>
    {{ $collections->links('partials.pagination') }}
@endsection
