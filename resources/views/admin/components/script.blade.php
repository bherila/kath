<script @cspNonce>
(() => {
    const form = document.getElementById('composition');
    const list = document.getElementById('elements');
    const add = form.querySelector('[data-add-element]');
    const status = form.querySelector('[data-layout-status]');
    const publish = document.querySelector('[data-publish-design]');
    const navigation = document.getElementById('navigation');
    let dirty = false;
    function refresh() {
        const rows = Array.from(list.children);
        for (const [i, row] of rows.entries()) {
            const kind = row.querySelector('[data-key=kind]').value;
            const shared = kind === 'part';
            const text = kind === 'text' || kind === 'heading';
            for (const input of row.querySelectorAll('[data-key]')) {
                input.name = 'nodes[' + i + '][' + input.dataset.key + ']';
                input.disabled = (input.dataset.key === 'text' && !text) || (input.dataset.key === 'part' && !shared);
                input.required = !input.disabled;
            }
            row.querySelector('textarea').hidden = !text;
            row.querySelector('[data-component]').hidden = !shared;
            const edit = row.querySelector('[data-edit-component]');
            const url = row.querySelector('[data-key=part]').selectedOptions[0]?.dataset.edit;
            edit.hidden = !url;
            if (url) edit.href = url;
            const links = row.querySelector('[data-navigation]');
            if (links) {
                links.hidden = !['header','footer'].includes(kind);
                links.onclick = () => { navigation.open = true; };
            }
            row.querySelector('[data-move=up]').disabled = i === 0;
            row.querySelector('[data-move=down]').disabled = i === rows.length - 1;
        }
        add.disabled = rows.length >= 32;
    }
    function changed() {
        dirty = true;
        status.textContent = 'Unsaved changes. Save to update the preview.';
        if (publish) publish.disabled = true;
        if (navigation) {
            navigation.open = false;
            navigation.inert = true;
        }
    }
    form.addEventListener('change', refresh);
    form.addEventListener('input', changed);
    form.addEventListener('submit', () => { dirty = false; });
    window.addEventListener('beforeunload', event => { if (dirty) event.preventDefault(); });
    add.onclick = () => {
        list.append(document.getElementById('new-element').content.cloneNode(true));
        refresh();
        changed();
        list.lastElementChild.querySelector('select').focus();
    };
    list.onclick = event => {
        const button = event.target.closest('[data-move]');
        if (!button) return;
        const row = button.closest('li');
        const next = row.nextElementSibling ?? row.previousElementSibling;
        if (button.dataset.move === 'up') row.previousElementSibling.before(row);
        else if (button.dataset.move === 'down') row.nextElementSibling.after(row);
        else row.remove();
        refresh();
        changed();
        ((row.isConnected ? row : next)?.querySelector('select') ?? add).focus();
    };
    refresh();
})();
</script>
