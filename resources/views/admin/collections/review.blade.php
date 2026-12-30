@extends('layouts.app')
@section('private','true')
@section('title','Review changes')
@section('content')
    @php
        $params = array_filter([$collection,$item]);
        $apply = route('admin.collections.apply',$params);
        $fields = $collection->live['fields'] ?? [];
        $choices = $item ? \App\Collections\Choices::forFields($fields) : [];
    @endphp
    <a class="link" href="{{ route('admin.collections.index') }}">All collections</a>
    @if ($item && !$collection->archived_at)
        <span aria-hidden="true"> / </span><a class="link" href="{{ route('admin.collections.items',$collection) }}">{{ $collection->draft['name'] }}</a>
    @endif
    <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
        <h1 class="page-title wrap-anywhere">{{ $item?->draft['values']['title'] ?? $collection->draft['name'] }}</h1>
        <span class="rounded-full bg-muted px-3 py-1 text-sm">{{ $record->status() }}</span>
    </div>
    @include('admin.collections.messages')
    @if (!$record->archived_at)
        <div class="my-6 flex flex-wrap items-center gap-4">
            <h2 class="mr-auto text-xl font-semibold">Review changes</h2>
            <a class="link" href="{{ route($item ? 'admin.collections.items.edit' : 'admin.collections.fields',$params) }}">Keep editing</a>
            @if ($record->status()!=='Published')
                <form method="post" action="{{ $apply }}">
                    @csrf
                    <input type="hidden" name="revision" value="{{ $record->revision }}">
                    <button class="button min-h-11" name="action" value="publish">Publish {{ $item ? 'item' : 'fields' }}</button>
                </form>
            @endif
        </div>
        @if (!$item)
            @php($published = $collection->items()->whereNotNull('live')->count())
            <p class="notice my-4">{{ $published }} published {{ Str::plural('item',$published) }} will use these fields.</p>
        @endif
        <div class="grid min-w-0 gap-5 sm:grid-cols-2">
            @foreach (['Live'=>$record->live,'Draft'=>$record->draft] as $label=>$data)
                <section class="card min-w-0 wrap-anywhere">
                    <h3 class="mb-4 font-semibold">{{ $label }}</h3>
                    @if (!$data)
                        <p class="field-hint">Not published</p>
                    @else
                        @include('admin.collections.snapshot')
                    @endif
                </section>
            @endforeach
        </div>
        @include('admin.collections.incoming')
        @if ($item || !$collection->system_key)
            <details class="mt-5 rounded border border-border px-4">
                <summary class="min-h-11 cursor-pointer py-3">Availability and archiving</summary>
                <p class="field-hint">Withdrawing hides the item from readers. Archiving also removes it from active lists. Version history is kept.</p>
                <form method="post" action="{{ $apply }}" class="my-4 flex flex-wrap gap-4">
                    @csrf
                    <input type="hidden" name="revision" value="{{ $record->revision }}">
                    @if ($record->live)<button class="button-quiet min-h-11" name="action" value="withdraw">Move back to drafts</button>@endif
                    <button class="button-quiet min-h-11 text-destructive" name="action" value="archive">Archive {{ $item ? 'item' : 'collection' }}</button>
                </form>
            </details>
        @endif
    @else
        <p class="notice mt-5">Choose a version below to restore it as a draft.</p>
    @endif
    <h2 class="mb-3 mt-8 text-xl font-semibold">Version history</h2>
    <div class="divide-y divide-border border-y border-border">
        @foreach ($versions as $version)
            <details class="py-3">
                <summary class="cursor-pointer py-2">Revision {{ $version->revision }} · {{ ucfirst($version->action) }} · {{ $version->created_at->format('M j, Y H:i') }} UTC</summary>
                <div class="my-3 max-w-xl wrap-anywhere">
                    @include('admin.collections.snapshot',['data'=>$version->snapshot,'fields'=>$version->fields ?? []])
                </div>
                @if ($version->revision!==$record->revision || $record->archived_at)
                    <form method="post" action="{{ $apply }}">
                        @csrf
                        <input type="hidden" name="revision" value="{{ $record->revision }}">
                        <input type="hidden" name="version" value="{{ $version->id }}">
                        <button class="button-quiet min-h-11" name="action" value="restore">Restore to draft</button>
                    </form>
                @endif
            </details>
        @endforeach
    </div>
    {{ $versions->links('partials.pagination') }}
@endsection
