@php
    // Images come from the searchable picker, so the whole photo library is never loaded here.
    $choices = \App\Collections\Choices::forFields(array_filter($fields, fn ($field) => ! in_array($field['type'], ['image', 'gallery'], true)), withIds: true);
    $prefix = $prefix ?? 'values';
    $saved = old($prefix, session()->hasOldInput('schema_revision') ? [] : null);
@endphp
@foreach ($fields as $field)
    @php
        $id = $field['id'];
        $type = $field['type'];
        $name = $prefix.'['.$id.']';
        $value = is_array($saved) ? ($saved[$id] ?? null) : ($values[$id] ?? null);
        $scalar = \App\Collections\Choices::scalar($value);
        $multiple = ($field['multiple'] ?? false) || $type === 'multi_choice';
    @endphp
    <fieldset class="min-w-0">
        <legend class="field-label">{{ $field['label'] }}@if ($field['unit'] ?? null) ({{ $field['unit'] }})@endif
            @if ($field['required'] ?? false)<span class="field-hint"> · required</span>@endif
        </legend>
        @if ($field['description'] ?? '')<p class="field-hint">{{ $field['description'] }}</p>@endif
        @switch($type)
            @case('long_text')
                <textarea class="field" aria-label="{{ $field['label'] }}" rows="5" maxlength="50000" name="{{ $name }}">{{ $scalar }}</textarea>
                @break
            @case('choice')
            @case('multi_choice')
            @case('boolean')
            @case('post')
            @case('reference')
                @php
                    $options = match ($type) {
                        'post' => $choices['posts'],
                        'reference' => $choices[$field['collection_id']] ?? [],
                        'boolean' => [1=>'Yes',0=>'No'],
                        default => \App\Collections\ChoiceLabels::pairs($field),
                    };
                    $selection = $multiple ? array_map([\App\Collections\Choices::class, 'scalar'], (array)$value) : [$scalar];
                    $missing = array_diff(array_filter($selection, fn ($s) => $s !== ''), array_keys($options));
                    foreach ($missing as $missingKey) {
                        $options = [$missingKey => 'Unavailable #'.$missingKey] + $options;
                    }
                @endphp
                @if ($multiple)
                    <div class="mt-1 max-h-56 overflow-y-auto rounded border border-border bg-card px-3">
                        @forelse ($options as $key => $label)
                            <label class="flex min-h-11 items-center gap-2"><input type="checkbox" class="accent-primary" name="{{ $name }}[]" value="{{ $key }}" @checked(in_array((string)$key, $selection, true))>{{ $label }}</label>
                        @empty
                            <p class="field-hint py-3">No items available yet.</p>
                        @endforelse
                    </div>
                @else
                    <select class="field min-h-11" name="{{ $name }}" aria-label="{{ $field['label'] }}">
                        <option value="">Choose…</option>
                        @foreach ($options as $key => $label)
                            <option value="{{ $key }}" @selected((string)$key === $scalar)>{{ $label }}</option>
                        @endforeach
                    </select>
                @endif
                @if ($missing)
                    <p class="field-error">A saved choice is no longer available. Restore it, or explicitly clear or replace it before saving.</p>
                @endif
                @break
            @case('link')
                @php
                    $linkId = \App\Collections\Choices::scalar($value['post_id'] ?? null);
                @endphp
                <label class="field-hint">Page or post
                    <select class="field min-h-11 text-foreground" name="{{ $name }}[post_id]">
                        <option value="">Choose…</option>
                        @if ($linkId !== '' && !isset($choices['posts'][$linkId]))
                            <option value="{{ $linkId }}" selected>Unavailable #{{ $linkId }} · Clear or replace this link</option>
                        @endif
                        @foreach ($choices['posts'] as $key => $label)
                            <option value="{{ $key }}" @selected((string)$key === $linkId)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field-hint mt-2 block">Or an external address
                    <input class="field text-foreground" name="{{ $name }}[url]" type="url" value="{{ \App\Collections\Choices::scalar($value['url'] ?? null) }}" placeholder="https://">
                </label>
                @break
            @case('gallery')
            @case('image')
                @php
                    $gallery = $type === 'gallery';
                    $images = $gallery ? array_values((array)$value) : [$value];
                    $photos = \App\Models\Upload::where('kind', 'photo')
                        ->whereIn('key', array_map(fn ($image) => \App\Collections\Choices::scalar($image['key'] ?? null), $images))
                        ->get(['key', 'name', 'widths'])->keyBy('key');
                @endphp
                <div class="space-y-2" data-library>
                    @foreach ($images as $position=>$image)
                        @include('admin.collections.image', ['assetName'=>$gallery ? $name.'['.$position.']' : $name])
                    @endforeach
                    @if ($gallery)
                        <template>@include('admin.collections.image', ['assetName'=>$name.'[__index__]', 'image'=>null])</template>
                        <button type="button" class="button-quiet min-h-11" data-add-image data-next="{{ count($images) }}">Add image</button>
                    @endif
                </div>
                @break
            @case('location')
                <input class="field min-h-11" aria-label="{{ $field['label'] }}" name="{{ $name }}" maxlength="100" inputmode="text" placeholder="39.1178, -106.4454" value="{{ $scalar }}">
                <p class="field-hint mt-1">Latitude, longitude. In most map apps, right-click or hold the place to copy them. Readers see exactly this place.</p>
                @break
            @case('track')
                @include('admin.collections.track', ['assets' => $choices['uploads']->get('track', collect())])
                @break
            @case('file')
                @php
                    $assets = $choices['uploads']->get('file', collect());
                @endphp
                @include('admin.collections.asset', ['assetName'=>$name, 'image'=>$value])
                @if (!$assets->count())<p class="field-hint">No matching uploads yet. Upload one in the content editor first.</p>@endif
                @break
            @default
                <input class="field min-h-11" aria-label="{{ $field['label'] }}" name="{{ $name }}" type="{{ $type === 'datetime' ? 'datetime-local' : $type }}"
                    value="{{ $scalar }}" @if ($type==='number') step="any" @endif @if ($id==='title') required maxlength="150" @elseif ($type==='text') maxlength="500" @endif>
        @endswitch
        @if (isset($field['default']) && $scalar === '')
            <button type="button" class="link min-h-11 text-sm wrap-anywhere" data-field-default="{{ \App\Collections\Choices::scalar($field['default']) }}">
                Use default · {{ is_bool($field['default']) ? ($field['default'] ? 'Yes' : 'No') : Str::limit(\App\Collections\ChoiceLabels::display($field,$field['default']),60) }}
            </button>
        @endif
        @error($prefix.'.'.$id)<p class="field-error">{{ $message }}</p>@enderror
    </fieldset>
@endforeach
@once
    <script @cspNonce>
        document.addEventListener('click', event => {
            const apply = event.target.closest('[data-field-default]');
            if (apply) {
                const input = apply.closest('fieldset').querySelector('input, textarea, select');
                input.value = apply.dataset.fieldDefault;
                input.dispatchEvent(new Event('input', { bubbles: true }));
                input.dispatchEvent(new Event('change', { bubbles: true }));
                input.focus();
                return;
            }
            const add = event.target.closest('[data-add-image]');
            if (add) {
                const library = add.closest('[data-library]');
                if (library.querySelectorAll('[data-asset]').length >= 60) return;
                const row = library.querySelector('template').content.cloneNode(true);
                const index = add.dataset.next++;
                for (const input of row.querySelectorAll('[name]')) input.name = input.name.replace('__index__', index);
                const image = row.firstElementChild;
                add.before(row);
                image.dispatchEvent(new CustomEvent('image-added', { bubbles: true }));
                image.querySelector('summary').focus();
            }
            const remove = event.target.closest('[data-remove-image]');
            if (remove) {
                const library = remove.closest('[data-library]');
                remove.closest('[data-asset]').remove();
                library.querySelector('[data-add-image]').focus();
            }
        });
    </script>
@endonce
