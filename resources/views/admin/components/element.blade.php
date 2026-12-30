@php
    $kind = is_string($node['kind']??null)?$node['kind']:'';
    $value = is_numeric($node['part']??null)?(int)$node['part']:0;
@endphp
<li class="rounded-lg border border-border bg-card p-3">
    <div class="flex flex-wrap items-center gap-2">
        <select class="field min-h-11 min-w-0 flex-1 basis-44" data-key="kind" required aria-label="Element type">
            @foreach ($elements as $key=>$label)
                <option value="{{ $key }}" @selected($key===$kind)>{{ $label }}</option>
            @endforeach
        </select>
        <div class="flex items-center">
            <button type="button" class="icon-button min-h-11 min-w-11 disabled:opacity-40" data-move="up" aria-label="Move earlier">↑</button>
            <button type="button" class="icon-button min-h-11 min-w-11 disabled:opacity-40" data-move="down" aria-label="Move later">↓</button>
            <button type="button" class="link min-h-11 text-sm text-destructive" data-move="remove">Remove</button>
        </div>
    </div>
    <div class="mt-2" data-text @if (!in_array($kind,['heading','text'])) hidden @endif>
        <textarea data-tags="design" class="field" data-key="text" aria-label="Text" maxlength="1000" rows="2">{{ is_string($node['text']??null)?$node['text']:'' }}</textarea>
    </div>
    <label class="mt-2 block" data-privacy @if ($kind!=='privacy') hidden @endif>Show as
        <select class="field min-h-11" data-key="open">
            <option value="0">Link that opens the choices</option>
            <option value="1" @selected(filter_var($node['open']??false, FILTER_VALIDATE_BOOLEAN))>Choices in full</option>
        </select>
    </label>
    <div class="mt-2 flex flex-wrap items-center gap-3" data-component @if ($kind!=='part') hidden @endif>
        <select class="field min-h-11 min-w-0 flex-1 basis-44" data-key="part" aria-label="Shared component">
            <option value="">Choose a published component</option>
            @foreach ($choices as $choice)
                <option value="{{ $choice->id }}" data-edit="{{ route('admin.components.edit',$choice) }}" @selected($value===$choice->id)>{{ $choice->name }}</option>
            @endforeach
        </select>
        <a class="link inline-flex min-h-11 items-center" data-edit-component target="_blank" rel="noopener">Edit shared component ↗</a>
    </div>
    @if ($hasMenu)
        <a class="link mt-2 inline-flex min-h-11 items-center" href="#navigation" data-navigation hidden>Edit navigation links</a>
    @endif
</li>
