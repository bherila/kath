{{-- $name: form group. $meta: saved choices. $auto: what a blank field uses. $insert: field names to offer. --}}
@php
    $insert ??= [];
    $retry = session()->hasOldInput($name);
    $was = fn ($key, $saved) => $retry ? old($name.'.'.$key) : $saved;
    $text = fn ($key, $saved) => is_string($found = $was($key, $saved)) ? $found : '';
    $siteName = filter_var($was('site_name', $meta['site_name'] ?? $auto['site_name']), FILTER_VALIDATE_BOOLEAN);
@endphp
@foreach (['title' => ['Search title', $titleMax], 'description' => ['Search description', $descriptionMax]] as $key => [$label, $max])
    <div>
        <div class="flex flex-wrap items-end justify-between gap-2">
            <label for="{{ $name }}-{{ $key }}" class="field-label">{{ $label }}</label>
            @if ($insert)
                <select class="field min-h-11 w-auto max-w-full py-1 text-sm" data-insert="{{ $name }}-{{ $key }}" aria-label="Insert a field in the {{ Str::lower($label) }}">
                    <option value="">Insert field</option>
                    @foreach ($insert as $field)<option>{{ $field }}</option>@endforeach
                </select>
            @endif
        </div>
        @if ($key === 'title')
            <input id="{{ $name }}-title" name="{{ $name }}[title]" maxlength="{{ $max }}" value="{{ $text('title', $meta['title'] ?? '') }}" placeholder="{{ $auto['title'] }}" class="field">
        @else
            <textarea id="{{ $name }}-description" name="{{ $name }}[description]" maxlength="{{ $max }}" rows="3" placeholder="{{ $auto['description'] }}" class="field">{{ $text('description', $meta['description'] ?? '') }}</textarea>
        @endif
        @error($name.'.'.$key)<p class="field-error">{{ $message }}</p>@enderror
    </div>
@endforeach
<div class="flex flex-wrap gap-x-6">
    <input type="hidden" name="{{ $name }}[site_name]" value="0">
    <label class="inline-flex min-h-11 items-center gap-2"><input type="checkbox" class="size-4 accent-primary" name="{{ $name }}[site_name]" value="1" @checked($siteName)> Add the site name</label>
    @unless ($noHide ?? false)
        <input type="hidden" name="{{ $name }}[hidden]" value="0">
        <label class="inline-flex min-h-11 items-center gap-2"><input type="checkbox" class="size-4 accent-primary" name="{{ $name }}[hidden]" value="1" @checked($was('hidden', $meta['hidden'] ?? false))> Hide from search engines</label>
    @endunless
</div>
<details @if (($meta['tags'] ?? []) || $errors->has($name.'.tags')) open @endif>
    <summary class="min-h-11 cursor-pointer py-2">Other meta tags</summary>
    <label for="{{ $name }}-tags" class="field-hint block">One per line, such as author = Example Name. You can also paste a tag.</label>
    <textarea id="{{ $name }}-tags" name="{{ $name }}[tags]" rows="3" maxlength="20000" class="field font-mono text-sm" spellcheck="false">{{ $text('tags', \App\Rules\MetaTags::text($meta['tags'] ?? [])) }}</textarea>
    @error($name.'.tags')<p class="field-error">{{ $message }}</p>@enderror
</details>
