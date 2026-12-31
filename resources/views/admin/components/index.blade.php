@extends('layouts.app')
@section('title', 'Design')
@section('private', 'true')
@section('content')
    <x-ui::page-header title="Design" description="Templates frame the page. Components are shared sections you can use in many places.">
        <x-slot:actions><a class="button-quiet min-h-11" href="{{ route('admin.settings.show', 'colors') }}">Theme colors</a></x-slot:actions>
    </x-ui::page-header>
    @include('admin.status')
    @if ($errors->any()) <p class="notice notice-error mt-4" role="alert">{{ $errors->first() }}</p> @endif
    <div class="mt-6 grid items-start gap-8 md:grid-cols-[minmax(0,1fr)_18rem]">
        <div class="space-y-8">
            @foreach (['template'=>'Page templates', 'component'=>'Shared components'] as $type=>$title)
                <section>
                    <h2 class="mb-3 text-xl font-semibold text-ui-heading">{{ $title }}</h2>
                    <ul class="divide-y divide-border rounded-lg border border-border bg-card">
                        @foreach ($parts->where('kind',$type) as $part)
                            <li>
                                <a class="flex min-h-14 flex-wrap items-center justify-between gap-2 px-4 py-3 hover:bg-ui-tint" href="{{ route('admin.components.edit',$part) }}">
                                    <span class="font-semibold wrap-anywhere">{{ $part->name }}</span>
                                    <span class="flex items-center gap-3 text-sm text-muted-foreground">
                                        @if ($part->code==='default') <span class="rounded-full bg-ui-selected px-2 py-1 text-ui-title">Default</span> @endif
                                        {{ $part->published===null?'Draft':($part->draft===$part->published?'Published':'Draft changes') }}
                                        <span aria-hidden="true">→</span>
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        </div>
        <x-ui::panel>
            <form method="post" action="{{ route('admin.components.store') }}" class="space-y-4">
                @csrf
                <h2 class="text-lg font-semibold">Create a design</h2>
                <label class="field-label block">Type
                    <select class="field min-h-11 font-normal" name="kind">
                        <option value="component">Shared component</option>
                        <option value="template" @selected(old('kind')==='template')>Page template</option>
                    </select>
                </label>
                <label class="field-label block">Name
                    <input class="field min-h-11 font-normal" name="name" maxlength="100" required placeholder="Announcement" value="{{ is_string(old('name')) ? old('name') : '' }}">
                </label>
                <button class="button min-h-11">Create draft</button>
                <p class="field-hint">New templates start with the default layout. The shared sections stay connected.</p>
            </form>
        </x-ui::panel>
    </div>
    @if ($archive->isNotEmpty())
        <details class="mt-8">
            <summary class="cursor-pointer text-lg font-semibold">Archive ({{ $archive->count() }})</summary>
            @foreach ($archive as $part)
                <form class="flex flex-wrap items-center justify-between gap-4 border-b border-border py-2" method="post" action="{{ route('admin.components.recover',$part->id) }}">
                    @csrf
                    <input type="hidden" name="revision" value="{{ $part->revision }}">
                    <span>{{ $part->name }} · {{ $part->kind }}</span>
                    <button class="button-quiet min-h-11">Restore as draft</button>
                </form>
            @endforeach
        </details>
    @endif
@endsection
