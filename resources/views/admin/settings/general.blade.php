<p class="field-hint wrap-anywhere">Site address <a class="link" href="{{ \App\Models\Site::urlRoot() }}">{{ \App\Models\Site::urlRoot() }}</a></p>
<label class="field-label block">Site name
    <input class="field font-normal" type="text" name="name" required maxlength="100" value="{{ old('name', $site['name']) }}">
</label>
<div>
    <label class="field-label" for="tagline">Tagline</label>
    <textarea data-tags="site" class="field" id="tagline" name="tagline" rows="2" maxlength="300" required>{{ old('tagline', $site['tagline']) }}</textarea>
</div>

@include('admin.tags', ['sets' => ['site' => \App\View\Tags::site()]])
