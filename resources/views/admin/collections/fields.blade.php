@extends('layouts.app')
@section('private','true')
@section('title',$collection->draft['name'].' fields')
@section('actions')
    <button class="button min-h-11" form="definition">Save fields</button>
@endsection
@section('content')
    @include('admin.collections.tabs')
    @php
        $fields = collect(old('fields',$collection->draft['fields']))->filter(fn ($field) => is_array($field) && is_string($field['type'] ?? null) && isset(\App\Collections\Fields::TYPES[$field['type']]))->values();
    @endphp
    <form method="post" id="definition" action="{{ route('admin.collections.fields.update',$collection) }}">
        @csrf @method('PUT')
        <input type="hidden" name="revision" value="{{ (int)old('revision',$collection->revision) }}">
        <label class="field-label block max-w-lg">Collection name
            <input class="field min-h-11 font-normal" required maxlength="100" name="name" value="{{ \App\Collections\Choices::scalar(old('name',$collection->draft['name'])) }}">
        </label>
        <p class="field-hint mt-2">Changing a label keeps all connections. Changes stay in draft until you publish the fields.</p>
        <div class="mt-6 grid items-start gap-6 lg:grid-cols-[17rem_minmax(0,1fr)]">
            <aside class="order-last rounded-lg border border-border p-4 lg:order-first">
                <h2 class="font-semibold">Add a field</h2>
                <div class="mt-2 grid gap-1 sm:grid-cols-2 lg:grid-cols-1">
                    @foreach (\App\Collections\Fields::TYPES as $value => $label)
                        <button type="button" data-add-field="{{ $value }}" class="min-h-11 rounded px-2 text-left text-sm hover:bg-muted"><span class="mr-2 text-primary" aria-hidden="true">+</span>{{ $label }}</button>
                        <template id="new-{{ $value }}">@include('admin.collections.field',['field'=>['type'=>$value], 'index'=>'__index__'])</template>
                    @endforeach
                </div>
            </aside>
            <div class="min-w-0">
                <div class="space-y-2" data-fields>
                    @foreach ($fields as $index=>$field)
                        @include('admin.collections.field')
                    @endforeach
                </div>
                <p class="field-hint mt-2" role="status" data-field-message></p>
            </div>
        </div>
        <input type="hidden" name="complete" value="1">
        <div class="mt-6 flex flex-wrap items-center justify-end gap-4">
            <a class="link" href="{{ route('admin.collections.fields',$collection) }}">Reset form</a>
            <button class="button min-h-11">Save and review</button>
        </div>
    </form>
    <script @cspNonce>
        (() => {
            const form = document.getElementById('definition');
            const fields = form.querySelector('[data-fields]');
            const message = form.querySelector('[data-field-message]');
            let next = fields.children.length;
            function update() {
                for (const row of fields.children) {
                    row.querySelector('[data-up]').disabled = !row.previousElementSibling;
                    row.querySelector('[data-down]').disabled = !row.nextElementSibling;
                }
            }
            form.addEventListener('input', event => {
                if (event.target.matches('[data-label]')) event.target.closest('[data-field]').querySelector('[data-title]').textContent = event.target.value.trim() || 'New field';
            });
            form.addEventListener('invalid', event => {
                const panel = event.target.closest('details');
                if (panel) panel.open = true;
            }, true);
            form.addEventListener('click', event => {
                const button = event.target.closest('button[type=button]');
                if (!button) return;
                const type = button.dataset.addField;
                if (type) {
                    if (fields.children.length >= 60) {
                        message.textContent = 'Each collection can have up to 60 fields.';
                        return;
                    }
                    const row = document.getElementById('new-' + type).content.firstElementChild.cloneNode(true);
                    for (const input of row.querySelectorAll('[name]')) input.name = input.name.replace('__index__', String(next));
                    next++;
                    fields.append(row);
                    row.querySelector('details').open = true;
                    row.querySelector('[data-label]').focus();
                    message.textContent = 'Field added. Give it a label.';
                } else {
                    const row = button.closest('[data-field]');
                    if (!row) return;
                    const title = row.querySelector('[data-title]').textContent;
                    if (button.hasAttribute('data-delete')) {
                        const target = row.nextElementSibling ?? row.previousElementSibling;
                        row.remove();
                        target?.querySelector('summary').focus();
                        message.textContent = title + ' removed from this form. Save to check dependencies.';
                    } else {
                        if (button.hasAttribute('data-up')) fields.insertBefore(row,row.previousElementSibling);
                        else if (button.hasAttribute('data-down')) fields.insertBefore(row.nextElementSibling,row);
                        update();
                        (button.disabled ? row.querySelector('summary') : button).focus();
                        message.textContent = title + ' moved to position ' + ([...fields.children].indexOf(row)+1) + '.';
                    }
                }
                update();
            });
            update();
        })();
    </script>
@endsection
