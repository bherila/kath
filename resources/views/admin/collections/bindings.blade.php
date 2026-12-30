<template id="binding-template">
    <fieldset class="space-y-2 rounded-lg border border-border px-3 pb-3">
        <legend class="px-1 text-sm font-semibold"></legend>
        <label class="field-label">Connected to
            <select class="field min-h-11 w-full" required></select>
        </label>
        <p class="field-hint wrap-anywhere" data-sample></p>
        <div class="grid grid-cols-2 gap-2">
            <label class="field-label">Before<input class="field min-h-11" data-before maxlength="100" placeholder="Label: "></label>
            <label class="field-label">After<input class="field min-h-11" data-after maxlength="100" placeholder=" units"></label>
        </div>
        <div class="flex flex-wrap items-center gap-x-3">
            <label class="mr-auto inline-flex min-h-11 items-center gap-2 text-sm"><input type="checkbox"> On cards</label>
            <button type="button" class="button-quiet min-h-11" data-up aria-label="Move line up">↑</button>
            <button type="button" class="button-quiet min-h-11" data-down aria-label="Move line down">↓</button>
            <button type="button" class="link min-h-11 text-sm" data-disconnect>Disconnect</button>
        </div>
    </fieldset>
</template>
@php
    $choices = [];
    foreach ($fields as $id=>$field) {
        $type = $field['type'];
        $example = $sample?->live['values'][$id] ?? null;
        $choices[$id] = [
            'label'=>$field['label'].' · '.$types[$type],
            'kind'=>match ($type) {
                'text', 'number', 'date', 'datetime', 'choice', 'multi_choice', 'boolean'=>'Text',
                'link', 'reference', 'post'=>'Link',
                default=>$types[$type],
            },
            'hint'=>match ($type) {
                'boolean'=>'Use 1 for Yes or 0 for No.',
                'date'=>'YYYY-MM-DD',
                'datetime'=>'YYYY-MM-DDTHH:MM',
                'choice'=>'Use the stored value before |. '.str_replace("\n",', ',\App\Collections\ChoiceLabels::lines($field)),
                default=>'',
            },
            'sample'=>!$sample ? '' : match(true) {
                \App\Collections\FieldValues::blank($example)=>'Empty for this item',
                $type==='boolean'=>$example ? 'Yes' : 'No',
                in_array($type,['reference','post'],true)=>'Linked',
                in_array($type,['choice','multi_choice'],true)=>Str::limit(\App\Collections\ChoiceLabels::display($field,$example),90),
                is_scalar($example)=>Str::limit((string)$example,90),
                default=>'Connected',
            },
        ];
    }
@endphp
<script @cspNonce>
(() => {
    const fields = @js($choices);
    const editor = document.getElementById('layout-editor');
    const list = document.getElementById('bindings');
    const chooser = document.getElementById('choose-field');
    const add = document.getElementById('connect');
    const save = document.getElementById('save-layout');
    const template = document.getElementById('binding-template');
    const publish = document.getElementById('publish-layout');
    const controls = editor.elements;
    let dirty = false;

    function changed() {
        dirty = true;
        if (publish) publish.disabled = true;
        document.getElementById('unsaved').textContent = 'Unsaved changes. Save to refresh the preview.';
    }
    function renumber() {
        add.disabled = !chooser.value || list.children.length >= 60;
        Array.from(list.children).forEach((row, i) => {
            const field = fields[row.querySelector('select').value];
            row.querySelector('legend').textContent = (i + 1) + ' · ' + field.kind;
            row.querySelector('[data-sample]').textContent = field.sample;
            row.querySelector('[data-up]').disabled = i === 0;
            row.querySelector('[data-down]').disabled = i === list.children.length - 1;
        });
    }
    function append(line) {
        if (!line || !Object.hasOwn(fields, line.field)) return;
        const row = template.content.firstElementChild.cloneNode(true);
        const select = row.querySelector('select');
        const before = row.querySelector('[data-before]');
        const after = row.querySelector('[data-after]');
        for (const [id, field] of Object.entries(fields)) {
            if (field.kind === fields[line.field].kind) select.add(new Option(field.label, id));
        }
        select.value = line.field;
        before.value = line.before ?? '';
        after.value = line.after ?? '';
        row.querySelector('[type=checkbox]').checked = !!line.card;
        select.addEventListener('change', () => {
            before.value = after.value = '';
            renumber();
        });
        row.querySelector('[data-up]').onclick = () => {
            list.insertBefore(row, row.previousElementSibling);
            renumber();
            select.focus();
            changed();
        };
        row.querySelector('[data-down]').onclick = () => {
            list.insertBefore(row.nextElementSibling, row);
            renumber();
            select.focus();
            changed();
        };
        row.querySelector('[data-disconnect]').onclick = () => {
            row.remove();
            renumber();
            chooser.focus();
            changed();
        };
        list.append(row);
    }
    function filterControls() {
        const field = fields[controls.filter.value];
        controls.operator.disabled = controls.match.disabled = !field;
        controls.match.required = !!field;
        document.getElementById('filter-hint').textContent = field?.hint ?? '';
    }
    (@js($bindings)).forEach(append);
    renumber();
    add.onclick = () => {
        append({field: chooser.value, card: true});
        renumber();
        list.lastElementChild.querySelector('select').focus();
        changed();
    };
    filterControls();
    controls.filter.addEventListener('change', filterControls);
    editor.addEventListener('input', event => { if (event.target !== chooser && !event.target.dataset.insert) changed(); });
    for (const chooser of editor.querySelectorAll('[data-insert]')) {
        chooser.addEventListener('change', () => {
            if (!chooser.value) return;
            const input = document.getElementById(chooser.dataset.insert);
            input.setRangeText('{' + chooser.value + '}', input.selectionStart, input.selectionEnd, 'end');
            chooser.value = '';
            input.focus();
            changed();
        });
    }
    editor.addEventListener('submit', () => {
        controls.bindings.value = JSON.stringify(Array.from(list.children, row => ({
            field: row.querySelector('select').value,
            before: row.querySelector('[data-before]').value,
            after: row.querySelector('[data-after]').value,
            card: row.querySelector('[type=checkbox]').checked
        })));
        dirty = false;
    });
    if (@js($retry)) changed();
    window.addEventListener('beforeunload', event => {
        if (dirty) {
            event.preventDefault();
            event.returnValue = true;
        }
    });
    save.disabled = false;
})();
</script>
