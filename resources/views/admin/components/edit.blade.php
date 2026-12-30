@extends('layouts.app')
@section('title', $part->name)
@section('private', 'true')
@section('content')
    @php
        $site=\App\Models\SiteSettings::read();
        $elements=\App\Layouts\LayoutLibrary::ELEMENTS;
        if ($part->kind!=='template') unset($elements['content']);
        $choices=$parts->where('kind','component')->whereNotNull('published')->except($part->id);
        $hasMenu=(bool)array_intersect(['header','footer'], array_column($preview, 'kind'));
        $pending=$part->draft!==$part->published;
        $used=$review['parents'] || $review['pages'] || $part->code==='default';
        $rows=$errors->has('revision')?$part->draft:old('nodes',$part->draft);
        $rows=is_array($rows)?array_slice(array_filter($rows,'is_array'),0,32):$part->draft;
    @endphp
    <nav aria-label="Breadcrumb" class="mb-4 flex flex-wrap items-center gap-2 text-sm">
        <a class="link" href="{{ route('admin.components.index') }}">Design</a> /
        {{ $part->kind==='template'?'Page template':'Shared component' }}
    </nav>
    <x-ui::page-header :title="$part->name" :description="$pending?'Private draft changes. Review before publishing.':'Published. Changes will stay private until you publish again.'">
        <x-slot:actions><a class="button-quiet min-h-11" href="#uses">Where it appears</a></x-slot:actions>
    </x-ui::page-header>
    @include('admin.status')
    @if ($errors->any()) <p class="notice notice-error mt-5" role="alert">{{ $errors->first() }}</p> @endif
    @if ($problem) <p class="notice notice-error mt-5" role="alert">{{ $problem }}</p> @endif
    <div class="mt-6 grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_19rem]">
        <div class="min-w-0 space-y-6">
            <form id="composition" action="{{ route('admin.components.update',$part) }}" method="post" class="space-y-4">
                @csrf @method('PUT')
                <input type="hidden" name="revision" value="{{ $part->revision }}">
                <label class="field-label block">Name in the editor
                    <input class="field min-h-11 font-normal" maxlength="100" name="name" required value="{{ !$errors->has('revision') && is_string(old('name')) ? old('name') : $part->name }}">
                </label>
                <h2 class="text-lg font-semibold text-ui-heading">Layout</h2>
                <p class="field-hint">{{ $part->kind==='template'?'Everything before Page content forms the header. Everything after it forms the footer.':'Use this section in a template, in another component or inside a page.' }} Edit shared sections in a new tab.</p>
                <ol class="space-y-2" id="elements">
                    @foreach ($rows as $node)
                        @include('admin.components.element')
                    @endforeach
                </ol>
                <template id="new-element">@include('admin.components.element',['node'=>['kind'=>'text']])</template>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <button class="button-quiet min-h-11" type="button" data-add-element>+ Add element</button>
                    <button class="button min-h-11">Save draft and preview</button>
                </div>
                <p class="field-hint" role="status" data-layout-status></p>
            </form>
            <section class="space-y-3" id="review">
                <h2 class="text-lg font-semibold text-ui-heading">Review saved design</h2>
                @foreach (['Published'=>$live,'Saved draft'=>$preview] as $label=>$nodes)
                    @continue(!$nodes || ($loop->first && !$pending))
                    <div class="overflow-hidden rounded-lg border border-border">
                        <h3 class="bg-muted px-4 py-2 text-sm font-semibold">{{ $label }}</h3>
                        <div class="shared-section justify-between bg-card p-4">
                            @include('layouts.parts.nodes')
                        </div>
                    </div>
                @endforeach
                @if ($pending && !$problem)
                    <p class="field-hint">This publishes the saved design everywhere it appears. Each nested component keeps its own published version.</p>
                    <form action="{{ route('admin.components.publish',$part) }}" method="post">
                        @csrf
                        <input type="hidden" name="revision" value="{{ $part->revision }}">
                        <input type="hidden" name="impact" value="{{ $review['impact'] }}">
                        <button class="button min-h-11" data-publish-design>Publish {{ $part->kind }}{{ $used?' everywhere':'' }}</button>
                    </form>
                @endif
            </section>
        </div>
        <aside id="uses" class="min-w-0 space-y-6 wrap-anywhere">
            <x-ui::panel>
                <h2 class="text-lg font-semibold text-ui-heading">Where it appears</h2>
                @if ($review['siteWide'])
                    <p class="mt-2 text-sm">Site default, including the home feed, category pages, contact page and post lists.</p>
                @endif
                <ul class="mt-3 space-y-1">
                    @foreach ($review['parents'] as $id=>$name)
                        <li><a class="link" href="{{ route('admin.components.edit',$id) }}">{{ $name }}</a></li>
                    @endforeach
                </ul>
                <details class="mt-3">
                    <summary class="cursor-pointer font-semibold">{{ count($review['pages']) }} published posts and pages</summary>
                    <ul class="mt-2 space-y-1 text-sm">
                        @foreach ($review['pages'] as $page)
                            <li><a class="link" href="{{ $page['url'] }}" target="_blank" rel="noopener">{{ $page['title'] }} · {{ $page['url'] }}</a></li>
                        @endforeach
                    </ul>
                </details>
                @if ($review['drafts'])
                    <p class="mt-3 field-hint">Also used in draft designs</p>
                    @foreach ($review['drafts'] as $id=>$name)
                        <a class="link block" href="{{ route('admin.components.edit',$id) }}">{{ $name }}</a>
                    @endforeach
                @endif
            </x-ui::panel>
            <details>
                <summary class="cursor-pointer font-semibold">Earlier versions ({{ $history->count() }})</summary>
                @foreach ($history as $version)
                    <form class="border-b border-border py-2 text-sm" action="{{ route('admin.components.restore',[$part,$version->id]) }}" method="post">
                        @csrf
                        <input type="hidden" name="revision" value="{{ $part->revision }}">
                        <p>{{ $version->published?'Published':'Draft' }} · {{ $version->created_at->format('M j, Y H:i') }} UTC</p>
                        <p class="field-hint">{{ $version->name }} · {{ count($version->nodes) }} elements</p>
                        <button class="link min-h-11">Restore to draft</button>
                    </form>
                @endforeach
            </details>
            @if ($part->code!=='default')
                <details>
                    <summary class="cursor-pointer font-semibold text-destructive">Archive {{ $part->kind }}</summary>
                    <p class="field-hint mt-2">{{ $used?'Remove the live uses listed above first.':'Saved versions stay available for recovery. Drafts that reference this design will need a replacement before publishing.' }}</p>
                    <form method="post" action="{{ route('admin.components.destroy',$part) }}">
                        @csrf @method('DELETE')
                        <input type="hidden" name="revision" value="{{ $part->revision }}">
                        <button class="link min-h-11 text-destructive disabled:opacity-50" @disabled($used)>Confirm archive</button>
                    </form>
                </details>
            @endif
        </aside>
    </div>
    @if ($hasMenu)
        <details class="mt-8 border-t border-border pt-4" id="navigation">
            <summary class="cursor-pointer py-2 text-lg font-semibold text-ui-heading">Edit navigation links</summary>
            <p class="mb-4 text-sm text-muted-foreground">Save design changes first. Publishing menus refreshes this page and updates the links on all live designs.</p>
            @include('admin.menu-form', $menuData+['embedded'=>true])
        </details>
    @endif
    @include('admin.components.script')
@endsection
