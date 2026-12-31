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

@include('admin.tags', ['sets' => ['site' => \App\View\Tags::site(), 'titles' => [
    ['id' => 'page', 'label' => 'Page title', 'group' => 'Titles', 'value' => 'Changes with the page'],
    ['id' => 'site', 'label' => 'Site name', 'group' => 'Titles', 'value' => $site['name']],
]]])
