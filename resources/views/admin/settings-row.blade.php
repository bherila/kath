<div data-row class="mt-4 flex flex-wrap items-end gap-3 border-t border-border pt-3">
    <label class="min-w-40 flex-1 text-sm">Label
        <input class="field text-base" data-field="label" required maxlength="{{ $isCategory ? 80 : 60 }}"
            name="{{ $group }}[{{ $index }}][label]" value="{{ $row['label'] ?? '' }}">
    </label>
    @if ($isCategory)
        <label class="min-w-40 flex-1 text-sm">Address after /
            <input class="field font-mono text-base read-only:border-border read-only:bg-muted" data-field="slug"
                required maxlength="60" name="categories[{{ $index }}][slug]" value="{{ $row['slug'] ?? '' }}"
                @readonly(isset($site['categories'][$row['slug'] ?? ''])) placeholder="day-hikes">
        </label>
        <label class="min-w-40 flex-1 text-sm">Shows
            <select class="field min-h-[2.625rem] text-base" data-field="page_id" name="categories[{{ $index }}][page_id]">
                <option value="">List of its posts</option>
                @foreach ($pages as $id => $title)<option value="{{ $id }}" @selected((string) $id === (string) ($row['page_id'] ?? ''))>{{ $title }}</option>@endforeach
            </select>
        </label>
    @else
        <label class="min-w-40 flex-1 text-sm">Address
            <input class="field text-base" data-field="url" type="url" name="social[{{ $index }}][url]"
                maxlength="1024" required value="{{ $row['url'] ?? '' }}" placeholder="https://">
        </label>
    @endif
    <div class="flex gap-2">
        <button type="button" data-up class="button-quiet disabled:opacity-40" aria-label="Move {{ $singular }} up">↑</button>
        <button type="button" data-down class="button-quiet disabled:opacity-40" aria-label="Move {{ $singular }} down">↓</button>
        <button type="button" class="link px-2">Remove</button>
    </div>
</div>
