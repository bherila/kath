@php
    $choices = \App\Collections\Choices::forFields($fields);
    $prefix = $prefix ?? 'values';
    $saved = old($prefix);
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
                        default => array_combine($field['options'], $field['options']),
                    };
                    $selection = $multiple ? array_map([\App\Collections\Choices::class, 'scalar'], (array)$value) : [$scalar];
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
                @if (array_diff(array_filter($selection, fn ($s) => $s !== ''), array_keys($options)))
                    <p class="field-error">A previous choice is unavailable. Check the selection before saving.</p>
                @endif
                @break
            @case('link')
                <label class="field-hint">Page or post
                    <select class="field min-h-11 text-foreground" name="{{ $name }}[post_id]">
                        <option value="">Choose…</option>
                        @foreach ($choices['posts'] as $key => $label)
                            <option value="{{ $key }}" @selected((string)$key === \App\Collections\Choices::scalar($value['post_id'] ?? null))>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field-hint mt-2 block">Or an external address
                    <input class="field text-foreground" name="{{ $name }}[url]" type="url" value="{{ \App\Collections\Choices::scalar($value['url'] ?? null) }}" placeholder="https://">
                </label>
                @break
            @case('gallery')
            @case('image')
            @case('file')
                @php
                    $gallery = $type === 'gallery';
                    $images = $gallery ? array_values((array)$value) : [$value];
                    $assets = $choices['uploads']->get($type === 'file' ? 'file' : 'photo', collect());
                @endphp
                <div class="space-y-2" data-library>
                    @foreach ($images as $position=>$image)
                        @include('admin.collections.asset', ['assetName'=>$gallery ? $name.'['.$position.']' : $name])
                    @endforeach
                    @if ($gallery)
                        <template>@include('admin.collections.asset', ['assetName'=>$name.'[__index__]', 'image'=>null])</template>
                        <button type="button" class="button-quiet min-h-11" data-add-image data-next="{{ count($images) }}">Add image</button>
                    @endif
                    @if (!$assets->count())<p class="field-hint">No matching uploads yet. Upload one in the content editor first.</p>@endif
                </div>
                @break
            @default
                <input class="field min-h-11" aria-label="{{ $field['label'] }}" name="{{ $name }}" type="{{ $type === 'datetime' ? 'datetime-local' : $type }}"
                    value="{{ $scalar }}" @if ($type==='number') step="any" @endif @if ($id==='title') required maxlength="150" @elseif ($type==='text') maxlength="500" @endif>
        @endswitch
        @error($prefix.'.'.$id)<p class="field-error">{{ $message }}</p>@enderror
    </fieldset>
@endforeach
@once
    <script @cspNonce>
        document.addEventListener('click', event => {
            const add = event.target.closest('[data-add-image]');
            if (add) {
                const library = add.closest('[data-library]');
                if (library.querySelectorAll('[data-asset]').length >= 60) return;
                const row = library.querySelector('template').content.cloneNode(true);
                const index = add.dataset.next++;
                for (const input of row.querySelectorAll('[name]')) input.name = input.name.replace('__index__', index);
                const select = row.querySelector('select');
                add.before(row);
                select.focus();
            }
            const remove = event.target.closest('[data-remove-image]');
            if (remove) {
                const library = remove.closest('[data-library]');
                remove.closest('[data-asset]').remove();
                library.querySelector('[data-add-image]').focus();
            }
        });
        document.addEventListener('change', event => {
            const select = event.target.closest('[data-asset] select');
            if (!select) return;
            const preview = select.closest('[data-asset]').querySelector('img');
            if (!preview) return;
            const src = select.selectedOptions[0]?.dataset.src;
            preview.hidden = !src;
            if (src) preview.src = src;
        });
    </script>
@endonce
