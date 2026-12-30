@php
    $parts=\App\Layouts\LayoutLibrary::all();
    $templates=$parts->where('kind','template')->whereNotNull('published');
    $selected=old('template_id',$post->template_id);
    $selected=is_numeric($selected) && $templates->has((int)$selected) ? (string)$selected : '';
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
    <div id="template-shortcuts">
        @foreach ($templates as $template)
            @php($key=$template->code==='default'?'':(string)$template->id)
            <div data-template="{{ $key }}" @if($key!==$selected) hidden @endif>
                <div class="flex flex-wrap items-center gap-x-4 text-sm">
                    <a class="link inline-flex min-h-11 items-center" href="{{ route('admin.components.edit',$template) }}" target="_blank" rel="noopener">Edit template ↗</a>
                    @foreach (array_unique(array_column($template->published,'part')) as $id)
                        @if ($parts->has($id))
                            <a class="link inline-flex min-h-11 items-center" href="{{ route('admin.components.edit',$id) }}" target="_blank" rel="noopener">Edit {{ $parts[$id]->name }} ↗</a>
                        @endif
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>
    <p class="field-hint">Designs open in another tab. Return here to continue editing this page. Publishing a design updates all its uses.</p>
</div>
<script @cspNonce>
(() => {
    const template = document.getElementById('template_id');
    const update = () => {
        document.querySelectorAll('#template-shortcuts [data-template]').forEach(row => {
            row.hidden = row.dataset.template !== template.value;
        });
    };
    template.addEventListener('change', update);
    window.addEventListener('pageshow', update);
    update();
})();
</script>
