<fieldset id="trip-cover" @if ($page) data-no-crop @endif class="min-w-0 space-y-3 rounded-lg border border-border p-4"
          data-initial="{{ json_encode($cover) }}" data-names="{{ json_encode($imageNames) }}"
          @if ($live->isPublished()) data-published="{{ json_encode($live->cover) }}" @endif
          data-url="{{ route('admin.photos.store', absolute: false) }}"
          data-side="{{ \App\Uploads\PhotoCopies::MAX_SIDE }}" data-bytes="{{ \App\Http\Requests\StoreFileRequest::maxBytes() }}">
    <legend class="field-label px-1">{{ $page ? 'Share image' : 'Cover image' }} <span class="font-normal text-muted-foreground">(optional)</span></legend>
    <p class="field-hint">{{ $page ? 'Blank uses the site’s default photo. The page stays as it is.' : 'Shown on trip cards and in shared links after publishing. The story stays as it is.' }}</p>
    <input type="hidden" name="cover[key]" value="{{ $cover['key'] ?? '' }}">
    <div data-selected @if (!$cover) hidden @endif>
        <div class="flex flex-wrap items-center gap-4">
            <img class="aspect-[3/2] w-full max-w-60 rounded-lg object-cover" alt="" data-preview
                 @if ($cover) src="{{ route('media', [$cover['key'], min($cover['widths'])]) }}" @endif>
            <div class="min-w-0">
                <p class="text-sm font-medium wrap-anywhere" data-name></p>
                <button class="link mr-4 min-h-11" type="button" data-change aria-controls="cover-choices">Change</button>
                <button class="link min-h-11 text-destructive" type="button" data-remove>Remove</button>
            </div>
        </div>
        <fieldset class="my-3" data-crop @if ($page) hidden @endif>
            <legend class="field-label">Keep in view</legend>
            <div class="mt-1 flex flex-wrap gap-1">
                @foreach (['start' => 'Top', 'center' => 'Center', 'end' => 'Bottom'] as $focus => $label)
                    <label class="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border border-border px-2 text-sm has-checked:border-primary has-checked:bg-muted">
                        <input type="radio" class="accent-primary" name="cover[focus]" value="{{ $focus }}" @checked(($cover['focus'] ?? 'center') === $focus)>
                        <span>{{ $label }}</span>
                    </label>
                @endforeach
            </div>
        </fieldset>
        <label class="field-label mt-3 block">Description for blind readers
            <input name="cover[alt]" value="{{ $cover['alt'] ?? '' }}" class="field min-h-11 font-normal" maxlength="500">
        </label>
    </div>
    <div id="cover-choices" @if ($cover) hidden @endif>
        @if ($choices)
            <p class="field-label">{{ $page ? 'On this page' : 'In this trip' }}</p>
            <div class="my-2 flex flex-wrap gap-2">
                @foreach ($choices as $choice)
                    <button type="button" class="rounded-lg hover:ring-2 hover:ring-primary" data-choice="{{ json_encode($choice) }}">
                        <img class="h-16 w-20 rounded-lg object-cover" loading="lazy" src="{{ route('media', [$choice['key'], min($choice['widths'])]) }}"
                             alt="{{ $choice['alt'] ?: 'Choose image '.$loop->iteration }}">
                    </button>
                @endforeach
            </div>
        @endif
        <div class="flex flex-wrap items-start gap-2">
            @include('admin.image-picker')
            <label class="button-quiet min-h-11 cursor-pointer has-focus-visible:ring-2">
                Upload <input class="sr-only" type="file" accept="image/*" data-upload>
            </label>
        </div>
    </div>
    <div data-changed hidden>
        <span class="rounded-full bg-muted px-2 py-1 text-sm font-medium">Changed</span>
        <button type="button" class="link ml-2 min-h-11" data-revert>Undo</button>
        <div class="text-sm text-muted-foreground">Live · @include('admin.cover-value', ['cover' => $live->cover, 'crop' => ! $page])</div>
    </div>
    <p data-message class="field-hint empty:hidden" role="status"></p>
    @if ($problem = $errors->first('cover') ?: $errors->first('cover.*'))<p class="field-error">{{ $problem }}</p>@endif
</fieldset>
