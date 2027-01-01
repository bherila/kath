@php($singular = $isCategory ? 'category' : 'social link')
<div data-group="{{ $group }}">
    {{-- Sent when every row is removed. The rows replace it. --}}
    <input type="hidden" name="{{ $group }}" value="">
    <div data-rows>
        @foreach ($rows as $index => $row)
            @include('admin.settings-row')
        @endforeach
    </div>
    <template>@include('admin.settings-row', ['row' => [], 'index' => 'new'])</template>
    <button class="button-quiet mt-4" type="button" data-add>Add {{ $singular }}</button>
    <p class="sr-only" role="status"></p>
</div>
<script @cspNonce>
    (() => {
        for (const section of document.querySelectorAll('[data-group]')) {
            const rows = section.querySelector('[data-rows]');
            const add = section.querySelector('[data-add]');
            const update = () => {
                [...rows.children].forEach((row, i) => {
                    for (const input of row.querySelectorAll('[data-field]')) {
                        input.name = section.dataset.group + '[' + i + '][' + input.dataset.field + ']';
                    }
                    row.querySelector('[data-up]').disabled = !i;
                    row.querySelector('[data-down]').disabled = i === rows.children.length - 1;
                });
            };
            update();
            add.addEventListener('click', () => {
                rows.append(section.querySelector('template').content.cloneNode(true));
                update();
                rows.lastElementChild.querySelector('input').focus();
            });
            rows.addEventListener('click', event => {
                const button = event.target.closest('button');
                if (!button) return;
                const row = button.closest('[data-row]');
                const label = row.querySelector('input').value;
                const next = row.nextElementSibling;
                if (button.hasAttribute('data-up')) rows.insertBefore(row, row.previousElementSibling);
                else if (button.hasAttribute('data-down')) rows.insertBefore(next, row);
                else row.remove();
                update();
                if (row.isConnected) {
                    (button.disabled ? row.querySelector('input') : button).focus();
                    section.querySelector('[role=status]').textContent = label + ' moved to position ' + ([...rows.children].indexOf(row) + 1);
                } else {
                    (next?.querySelector('input') ?? add).focus();
                    section.querySelector('[role=status]').textContent = label + ' removed. Save to make this change live.';
                }
            });
        }
    })();
</script>
