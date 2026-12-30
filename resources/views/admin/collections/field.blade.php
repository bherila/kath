@php
    $group = "fields[$index]";
    $id = \App\Collections\Choices::scalar($field['id'] ?? null);
    $label = \App\Collections\Choices::scalar($field['label'] ?? null);
    $type = $field['type'];
    $locked = in_array($id,$collection->protectedFields(),true);
    $typeLabel = \App\Collections\Fields::TYPES[$type];
    $default = \App\Collections\Choices::scalar($field['default'] ?? null);
@endphp
<div class="flex items-start rounded-lg border border-border bg-card" data-field>
    <details class="min-w-0 flex-1" @if ($index===0 || $errors->any()) open @endif>
        <summary class="min-h-11 cursor-pointer rounded-lg px-3 py-3 hover:bg-muted">
            <span class="font-semibold wrap-anywhere" data-title>{{ $label ?: 'New field' }}</span>
            <span class="field-hint ml-2">{{ $typeLabel }}</span>
        </summary>
        <div class="space-y-4 px-4 pb-4 pt-1">
            @if ($id)<input type="hidden" name="{{ $group }}[id]" value="{{ $id }}">@endif
            @if (!$locked && $type==='text')
                <label class="field-label block">Field type
                    <select class="field min-h-11 font-normal" name="{{ $group }}[type]">
                        <option value="text">Text</option><option value="long_text">Long text / Markdown</option>
                    </select>
                </label>
            @else
                <input type="hidden" name="{{ $group }}[type]" value="{{ $type }}">
            @endif
            <label class="field-label block">Label
                <input data-label required name="{{ $group }}[label]" class="field min-h-11 font-normal" value="{{ $label }}" maxlength="100">
            </label>
            <label class="field-label block">Instructions for editors
                <input class="field min-h-11 font-normal" name="{{ $group }}[description]" maxlength="500" value="{{ \App\Collections\Choices::scalar($field['description'] ?? null) }}">
            </label>
            @if ($type==='number')
                <label class="field-label block">Unit
                    <input class="field min-h-11 max-w-40 font-normal" name="{{ $group }}[unit]" maxlength="30" @readonly($locked) value="{{ \App\Collections\Choices::scalar($field['unit'] ?? null) }}">
                </label>
            @endif
            @if (in_array($type,['choice','multi_choice']) && !$locked)
                <label class="field-label block">Choices, one per line
                    <textarea class="field font-normal" required name="{{ $group }}[choices]" rows="4">{{ isset($field['choices']) ? \App\Collections\Choices::scalar($field['choices']) : \App\Collections\ChoiceLabels::lines($field) }}</textarea>
                    <span class="field-hint block">To rename West, write <code>West | Western range</code>. Keep West as the stored value for defaults, imports and filters.</span>
                </label>
            @endif
            @if ($type==='reference')
                <label class="field-label block">Related collection
                    @if ($id)<input type="hidden" name="{{ $group }}[collection_id]" value="{{ (int)($field['collection_id'] ?? 0) }}">@endif
                    <select class="field min-h-11 font-normal" required name="{{ $group }}[collection_id]" @disabled($id)>
                        <option value="">Choose…</option>
                        @foreach ($other as $option)<option value="{{ $option->id }}" @selected((int)($field['collection_id'] ?? 0)===$option->id)>{{ $option->draft['name'] }}</option>@endforeach
                    </select>
                </label>
            @endif
            @if (in_array($type,['reference','post']))
                @if ($id)<input type="hidden" name="{{ $group }}[multiple]" value="{{ (int)($field['multiple'] ?? false) }}">@endif
                <label class="flex min-h-11 items-center gap-2"><input type="checkbox" class="accent-primary" name="{{ $group }}[multiple]" value="1" @disabled($id) @checked($field['multiple'] ?? false)> Allow several</label>
            @endif
            @if (!$locked && in_array($type,\App\Collections\Fields::SCALARS,true))
                <label class="field-label block">Default for new items
                    @if ($type==='boolean')
                        <select class="field min-h-11 font-normal" name="{{ $group }}[default]">
                            <option value="">No default</option><option value="1" @selected($default==='1')>Yes</option><option value="0" @selected($default==='0')>No</option>
                        </select>
                    @else
                        <input class="field min-h-11 font-normal" type="{{ match ($type) {'date','number'=>$type,'datetime'=>'datetime-local',default=>'text'} }}" @if($type==='number')step="any"@endif name="{{ $group }}[default]" value="{{ $default }}">
                    @endif
                </label>
            @endif
            @if ($locked)<input type="hidden" name="{{ $group }}[required]" value="{{ (int)($field['required'] ?? false) }}">@endif
            <label class="flex min-h-11 items-center gap-2"><input class="accent-primary" type="checkbox" name="{{ $group }}[required]" value="1" @checked($field['required'] ?? false) @disabled($locked)> Required to publish</label>
            @if ($uses[$id] ?? [])
                <p class="field-hint">Used in
                    @foreach ($uses[$id] as $itemId=>$itemTitle)
                        <a class="link" href="{{ route('admin.collections.items.edit',[$collection,$itemId]) }}">{{ $itemTitle }}</a>@if (!$loop->last), @endif
                    @endforeach
                </p>
            @endif
            @unless ($locked)
                <button type="button" class="link min-h-11 text-destructive" data-delete @disabled(isset($uses[$id]))>Delete field</button>
                @if (isset($uses[$id]))<p class="field-hint">Clear saved values before deleting this field.</p>@endif
            @endunless
        </div>
    </details>
    <div class="flex px-1">
        <button type="button" class="size-11 rounded hover:bg-muted disabled:opacity-40" data-up aria-label="Move {{ $label }} up">↑</button>
        <button type="button" class="size-11 rounded hover:bg-muted disabled:opacity-40" data-down aria-label="Move {{ $label }} down">↓</button>
    </div>
</div>
