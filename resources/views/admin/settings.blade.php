@extends('layouts.app')
@section('title', 'Settings')
@section('private', 'true')
@section('content')
    @php
        $categories = collect($site['categories'])->map(fn ($label, $slug) => compact('label', 'slug'))->values()->all();
        $categories = old('categories', $categories);
        $social = old('social', session()->hasOldInput('revision') ? [] : $site['social']);
    @endphp
    <div class="mx-auto max-w-3xl">
        <h1 class="page-title">Settings</h1>
        <p class="mt-2 text-muted-foreground">Changes go live as soon as you save. Only the site administrator can change who edits this site.</p>
        @include('admin.status')
        @if ($errors->any())
            <div class="notice notice-error mt-6" role="alert">
                <p class="font-medium">Settings weren't saved.</p>
                <ul class="list-disc pl-5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
                @error('revision')<a class="link" href="{{ route('admin.settings.index') }}">Reload settings</a>@enderror
            </div>
        @endif

        <form method="post" action="{{ route('admin.settings.update') }}" class="mt-8 space-y-6">
            @csrf
            @method('PUT')
            <input type="hidden" name="revision" value="{{ old('revision', $site['revision']) }}">
            <section class="card space-y-4">
                <h2 class="text-xl font-semibold">Site identity</h2>
                <p class="field-hint wrap-anywhere">Verified address <a class="link" href="{{ \App\Models\Site::urlRoot() }}">{{ \App\Models\Site::urlRoot() }}</a></p>
                <label class="field-label block">Site name
                    <input class="field font-normal" type="text" name="name" required maxlength="100" value="{{ old('name', $site['name']) }}">
                </label>
                <div>
                    <label class="field-label" for="tagline">Tagline</label>
                    <textarea data-tags="site" class="field" id="tagline" name="tagline" rows="2" maxlength="300" required>{{ old('tagline', $site['tagline']) }}</textarea>
                </div>
                <fieldset>
                    <legend class="field-label">Theme palette</legend>
                    <p class="field-hint">Choose one palette for the site and its editor. Each includes a light and dark version.</p>
                    <div class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-3">
                        @foreach (\BWH\Ui\Accent::cases() as $accent)
                            <label data-accent="{{ $accent->value }}" class="flex min-h-11 cursor-pointer items-center gap-2 rounded-md border border-ui-bar-line bg-ui-bar px-3 font-medium text-ui-title has-checked:ring-2">
                                <input type="radio" name="palette" value="{{ $accent->value }}" @checked(old('palette',$site['palette']) === $accent->value)>
                                {{ $accent->label() }}
                            </label>
                        @endforeach
                        <label class="flex min-h-11 cursor-pointer items-center gap-2 rounded-md border border-border px-3 font-medium text-primary has-checked:ring-2">
                            <input type="radio" name="palette" value="custom" @checked(old('palette',$site['palette']) === 'custom')>
                            Custom
                        </label>
                    </div>
                </fieldset>
                <div>
                    <h3 class="field-label">Custom accent colors</h3>
                    <p class="field-hint">Links and buttons need a contrast ratio of at least 4.5 to 1 in each theme.</p>
                    <div class="mt-3 flex flex-wrap gap-x-10 gap-y-3">
                        @foreach (['accent_light' => 'Light theme', 'accent_dark' => 'Dark theme'] as $field => $label)
                            <div>
                                <label class="flex items-center gap-2">
                                    <input type="color" name="{{ $field }}" class="size-10 cursor-pointer rounded border border-field"
                                        value="{{ old($field, $site[$field]) }}">
                                    {{ $label }}
                                    <output class="font-mono text-sm text-muted-foreground">{{ old($field, $site[$field]) }}</output>
                                </label>
                                @error($field)<p class="field-error">{{ $message }}</p>@enderror
                            </div>
                        @endforeach
                    </div>
                </div>
            </section>

            @foreach (['categories' => 'Categories', 'social' => 'Social links'] as $group => $title)
                @php
                    $isCategory = $group === 'categories';
                    $rows = $isCategory ? $categories : $social;
                    $singular = $isCategory ? 'category' : 'social link';
                @endphp
                <section class="card" data-group="{{ $group }}">
                    <h2 class="text-xl font-semibold">{{ $title }}</h2>
                    <p class="field-hint mt-1">
                        @if ($isCategory)
                            Rename or reorder categories without changing their addresses. New addresses become permanent when saved.
                            Remove a category only after removing its uses in posts, drafts and menus.
                        @else
                            These links appear in the footer. Use the full HTTPS address for each profile.
                        @endif
                    </p>
                    <div data-rows>
                        @foreach ($rows as $index => $row)
                            @include('admin.settings-row')
                        @endforeach
                    </div>
                    <template>@include('admin.settings-row', ['row' => [], 'index' => 'new'])</template>
                    <button class="button-quiet mt-4" type="button" data-add>Add {{ $singular }}</button>
                    <p class="sr-only" role="status"></p>
                </section>
            @endforeach

            <section class="card space-y-4">
                <h2 class="text-xl font-semibold">Search and sharing</h2>
                <div>
                    <label class="field-label" for="title_format">Page titles</label>
                    <input data-tags="titles" class="field" id="title_format" name="title_format" maxlength="100" required value="{{ old('title_format', $site['title_format']) }}">
                </div>
                <div>
                    <label class="field-label" for="description">Default description</label>
                    <p class="field-hint">Leave blank to use the tagline. Posts and pages keep their own summaries.</p>
                    <textarea data-tags="site" class="field" id="description" name="description" maxlength="320" rows="3">{{ old('description', $site['description']) }}</textarea>
                </div>
                <div>
                    <h3 class="field-label">Default preview photo</h3>
                    <p class="field-hint">Choose a photo suitable for sharing publicly. The preview uses a processed copy.</p>
                    <input type="hidden" name="preview_key" value="{{ $photo?->key }}">
                    <div id="chosen-photo" class="mt-3 flex items-center gap-4" @if (! $photo) hidden @endif>
                        <img class="h-20 w-32 rounded object-cover" @if ($photo) src="{{ route('media', [$photo->key, min($photo->widths)]) }}" @endif alt="">
                        <span class="min-w-0 flex-1 wrap-anywhere">{{ $photo?->name }}</span>
                        <button class="link" type="button">Remove</button>
                    </div>
                    <div class="mt-4">@include('admin.image-picker')</div>
                </div>
                <div>
                    <label class="field-label" for="meta-tags">Other meta tags</label>
                    <p class="field-hint">Added to every public page. One per line, such as author = Example Name. You can also paste a tag, such as a verification code.</p>
                    <textarea class="field font-mono text-sm" id="meta-tags" name="meta_tags" rows="3" maxlength="20000" spellcheck="false">{{ old('meta_tags', \App\Rules\MetaTags::text($site['tags'])) }}</textarea>
                </div>
            </section>
            <div class="flex flex-wrap items-center justify-end gap-6">
                <a class="link" href="{{ route('admin.settings.index') }}">Discard changes</a>
                <button class="button" type="submit">Save settings</button>
            </div>
        </form>
    </div>
    @include('admin.tags', ['sets' => ['site' => \App\View\Tags::site(), 'titles' => [
        ['id' => 'page', 'label' => 'Page title', 'group' => 'Titles', 'value' => 'Changes with the page'],
        ['id' => 'site', 'label' => 'Site name', 'group' => 'Titles', 'value' => $site['name']],
    ]]])
    <script @cspNonce>
        (() => {
            for (const input of document.querySelectorAll('input[type=color]')) {
                input.addEventListener('input', () => { input.nextElementSibling.value = input.value; });
            }
            for (const section of document.querySelectorAll('[data-group]')) {
                const rows = section.querySelector('[data-rows]');
                const add = section.querySelector('[data-add]');
                const update = () => {
                    [...rows.children].forEach((row, i) => {
                        for (const input of row.querySelectorAll('input')) {
                            input.name = section.dataset.group + '[' + i + '][' + input.dataset.field + ']';
                        }
                        row.querySelector('[data-up]').disabled = !i;
                        row.querySelector('[data-down]').disabled = i === rows.children.length - 1;
                    });
                };
                update();
                add.addEventListener('click', () => {
                    rows.append(section.querySelector('template').content.cloneNode(true));
                    update();
                    rows.lastElementChild.querySelector('input').focus();
                });
                rows.addEventListener('click', event => {
                    const button = event.target.closest('button');
                    if (!button) return;
                    const row = button.closest('[data-row]');
                    const label = row.querySelector('input').value;
                    const next = row.nextElementSibling;
                    if (button.hasAttribute('data-up')) rows.insertBefore(row, row.previousElementSibling);
                    else if (button.hasAttribute('data-down')) rows.insertBefore(next, row);
                    else row.remove();
                    update();
                    if (row.isConnected) {
                        (button.disabled ? row.querySelector('input') : button).focus();
                        section.querySelector('[role=status]').textContent = label + ' moved to position ' + ([...rows.children].indexOf(row) + 1);
                    } else {
                        (next?.querySelector('input') ?? add).focus();
                        section.querySelector('[role=status]').textContent = label + ' removed. Save to make this change live.';
                    }
                });
            }
        })();
    </script>
@endsection
