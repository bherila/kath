@extends('layouts.app')
@section('private','true')
@section('title',$item?->draft['values']['title'] ?? 'New item')
@section('content')
    <a class="link" href="{{ route('admin.collections.items',$collection) }}">All {{ $collection->draft['name'] }}</a>
    <h1 class="page-title mt-3 wrap-anywhere">{{ $item?->draft['values']['title'] ?? 'New item' }}</h1>
    @include('admin.collections.messages')
    <div class="mt-6 grid gap-8 lg:grid-cols-[minmax(0,1fr)_18rem]">
        <form method="post" class="min-w-0 space-y-5" action="{{ $item ? route('admin.collections.items.update',[$collection,$item]) : route('admin.collections.items.store',$collection) }}">
            @csrf
            @if($item) @method('PUT') @endif
            <input type="hidden" name="revision" value="{{ (int)old('revision',$item?->revision ?? 0) }}">
            <input type="hidden" name="schema_revision" value="{{ (int)old('schema_revision',$collection->published_revision) }}">
            <label class="field-label block">Address
                <input class="field min-h-11" name="slug" maxlength="150" placeholder="Generated from the name" value="{{ \App\Collections\Choices::scalar(old('slug',$item?->draft['slug'] ?? '')) }}">
            </label>
            @php
                $fields = $collection->live['fields'];
                $values = $item?->draft['values'] ?? collect($fields)->whereNotNull('default')->pluck('default','id')->all();
            @endphp
            @include('admin.collections.inputs',['prefix'=>'values'])
            <input type="hidden" name="complete" value="1">
            <div class="flex flex-wrap items-center gap-3">
                <button class="button min-h-11" name="next" value="review">Save and review</button>
                <button class="button-quiet min-h-11">Save draft</button>
            </div>
        </form>
        <aside class="space-y-4">
            <p class="field-hint">Required fields are checked at publication. Give even a draft a name so you can find it again.</p>
            @if ($item)
                <div class="card">
                    <h2 class="font-semibold">{{ $item->status() }}</h2>
                    <a class="link mt-1 inline-flex min-h-11 items-center" href="{{ route('admin.collections.review',[$collection,$item]) }}">Review &amp; history</a>
                    @include('admin.collections.incoming')
                </div>
                @includeIf('admin.collections.extras')
            @endif
        </aside>
    </div>
@endsection
