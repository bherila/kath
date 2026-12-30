@php
    $parts=\App\Layouts\LayoutLibrary::all();
    $templates=$parts->where('kind','template')->whereNotNull('published');
    $selected=old('template_id',$post->template_id);
    $template=$templates->get(is_numeric($selected)?(int)$selected:null) ?? $templates->firstWhere('code','default');
@endphp
<div>
    <label class="field-label" for="template_id">Page template</label>
    <select name="template_id" class="field min-h-11" id="template_id">
        <option value="">Site default</option>
        @foreach ($templates as $design)
            @continue($design->code === 'default')
            <option value="{{ $design->id }}" @selected((string)$selected === (string)$design->id)>{{ $design->name }}</option>
        @endforeach
    </select>
    @error('template_id')<p class="field-error">{{ $message }}</p>@enderror
    @include('admin.live-value',['key'=>'template_id'])
    @if ($template)
        <div class="flex flex-wrap items-center gap-x-4 text-sm">
            <a class="link inline-flex min-h-11 items-center" href="{{ route('admin.components.edit',$template) }}" target="_blank" rel="noopener">Edit template</a>
            @foreach (array_unique(array_column($template->published,'part')) as $id)
                @if ($parts->has($id))
                    <a class="link inline-flex min-h-11 items-center" href="{{ route('admin.components.edit',$id) }}" target="_blank" rel="noopener">Edit {{ $parts[$id]->name }}</a>
                @endif
            @endforeach
        </div>
        <p class="field-hint">Shared designs open in a new tab. Publishing a design updates every page that uses it.</p>
    @endif
</div>
