<script @cspNonce>
(() => {
    const form = document.getElementById('composition');
    const list = document.getElementById('elements');
    const add = form.querySelector('[data-add-element]');
    const status = form.querySelector('[data-layout-status]');
    const publish = document.querySelector('[data-publish-design]');
    const navigation = document.getElementById('navigation');
    const widths = document.querySelectorAll('[data-design-width]');
    for (const button of widths) button.onclick = () => {
        const phone = button.dataset.designWidth === 'phone';
        widths.forEach(item => item.setAttribute('aria-pressed', String(item === button)));
        for (const preview of document.querySelectorAll('[data-design-preview]')) {
            preview.classList.toggle('max-w-sm', phone);
            preview.querySelectorAll('nav[aria-label="Main"]').forEach(nav => nav.classList.toggle('sm:w-auto', !phone));
        }
    };
    for (const link of document.querySelectorAll('[data-design-preview] a')) {
        link.target = '_blank';
        link.relList.add('noopener');
    }

    // Only one editor may own pending work in this tab. Menu publication reloads
    // the screen, and design saves do not carry the embedded menu form.
    navigation?.addEventListener('menu-editing', () => {
        for (const control of form.elements) control.disabled = true;
        document.querySelectorAll('#uses button, [data-publish-design]').forEach(button => button.disabled = true);
        status.textContent = 'Publish or discard your menu changes below to continue editing this design.';
    });
    let dirty = false;
    function refresh() {
        const rows = Array.from(list.children);
        for (const [i, row] of rows.entries()) {
            const kind = row.querySelector('[data-key=kind]').value;
            const shared = kind === 'part';
            const text = kind === 'text' || kind === 'heading';
            for (const input of row.querySelectorAll('[data-key]')) {
                input.name = 'nodes[' + i + '][' + input.dataset.key + ']';
                input.disabled = (input.dataset.key === 'text' && !text) || (input.dataset.key === 'part' && !shared) || (input.dataset.key === 'open' && kind !== 'privacy');
                // Its tag field takes the focus, so the server says when text is missing.
                input.required = !input.disabled && input.dataset.key !== 'text';
            }
            row.querySelector('[data-text]').hidden = !text;
            row.querySelector('[data-component]').hidden = !shared;
            row.querySelector('[data-privacy]').hidden = kind !== 'privacy';
            const edit = row.querySelector('[data-edit-component]');
            const url = row.querySelector('[data-key=part]').selectedOptions[0]?.dataset.edit;
            edit.hidden = !url;
            if (url) edit.href = url;
            const links = row.querySelector('[data-navigation]');
            if (links) {
                links.hidden = dirty || !['header','footer'].includes(kind);
                links.onclick = () => { navigation.open = true; };
            }
            row.querySelector('[data-move=up]').disabled = i === 0;
            row.querySelector('[data-move=down]').disabled = i === rows.length - 1;
        }
        add.disabled = rows.length >= 32;
    }
    function changed() {
        if (dirty) return;
        dirty = true;
        status.textContent = 'Unsaved changes. Save to update the preview.';
        if (publish) publish.disabled = true;
        if (navigation) {
            navigation.open = false;
            navigation.hidden = true;
            document.querySelector('[data-menu-locked]').hidden = false;
            list.querySelectorAll('[data-navigation]').forEach(link => link.hidden = true);
        }
    }
    form.addEventListener('change', refresh);
    form.addEventListener('input', changed);
    form.addEventListener('submit', () => { dirty = false; });
    window.addEventListener('beforeunload', event => {
        if (dirty) {
            event.preventDefault();
            event.returnValue = true;
        }
    });
    add.onclick = () => {
        list.append(document.getElementById('new-element').content.cloneNode(true));
        document.dispatchEvent(new Event('tags:added'));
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
    @if ($errors->any() && !$errors->has('revision') && is_array(old('nodes')))
        changed();
    @endif
})();
</script>
