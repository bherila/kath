<script @cspNonce>
(() => {
    const form = document.getElementById('menus');
    const limit = {{ \App\Models\SiteMenu::MAX_LINKS }};
    const initial = @js($menus);
    const groups = ['header', 'footer'];
    let dirty = false;
    window.addEventListener('beforeunload', event => {
        if (dirty) {
            event.preventDefault();
            event.returnValue = true;
        }
    });
    form.querySelector('[data-discard-menu]').addEventListener('click', event => {
        if (!(event.ctrlKey || event.metaKey || event.shiftKey || event.altKey)) dirty = false;
    });
    const publish = document.getElementById('publish');
    const status = document.getElementById('menu-status');
    const error = document.getElementById('menu-error');
    const list = group => form.querySelector('#' + group + ' ol');
    const input = (row, key) => row.querySelector('[data-input="' + key + '"]');
    const action = (row, key) => row.querySelector('[data-act="' + key + '"]');
    const label = row => input(row, 'label').value.trim() || 'New link';

    function refresh(group, message) {
        const rows = Array.from(list(group).children);
        const preview = form.querySelector('[data-preview="' + group + '"]');
        preview.replaceChildren();
        form.querySelector('#' + group + ' [data-empty]').hidden = rows.length !== 0;
        form.querySelector('[data-add="' + group + '"]').disabled = rows.length >= limit;
        rows.forEach((row, index) => {
            const name = label(row);
            const target = input(row, 'target');
            const external = target.value === 'external';
            const hidden = input(row, 'hidden').checked;
            const url = input(row, 'url');
            url.disabled = !external;
            url.closest('label').hidden = !external;
            row.querySelector('[data-label]').textContent = name;
            row.querySelector('[data-path]').textContent = external ? url.value || 'External website' :
                target.selectedOptions[0]?.textContent || 'Unavailable. Choose a new destination or remove this link.';
            row.querySelector('[data-hidden]').hidden = !hidden;
            action(row, 'up').disabled = index === 0;
            action(row, 'down').disabled = index === rows.length - 1;
            for (const direction of ['up','down']) {
                action(row, direction).setAttribute('aria-label', 'Move ' + name + ' ' + direction);
            }
            if (!hidden) {
                const item = document.createElement('span');
                item.textContent = name;
                preview.append(item);
            }
        });
        if (message) {
            if (!dirty) {
                dirty = true;
                form.dispatchEvent(new Event('menu-editing', { bubbles: true }));
            }
            status.textContent = message + ' Not live yet.';
            publish.disabled = false;
        }
    }

    function add(group, entry = {}) {
        const row = document.getElementById('menu-row').content.firstElementChild.cloneNode(true);
        const fields = row.querySelector('[data-fields]');
        const edit = action(row, 'edit');
        list(group).append(row);
        for (const key of ['label','target','url']) input(row,key).value = entry[key] ?? '';
        input(row,'hidden').checked = Boolean(Number(entry.hidden));
        edit.onclick = () => {
            fields.hidden = !fields.hidden;
            edit.textContent = fields.hidden ? 'Edit' : 'Done';
            edit.setAttribute('aria-expanded', String(!fields.hidden));
            if (!fields.hidden) input(row,'label').focus();
        };
        for (const direction of ['up','down']) {
            action(row,direction).onclick = () => {
                if (direction === 'up') row.previousElementSibling.before(row);
                else row.nextElementSibling.after(row);
                const rows = Array.from(list(group).children);
                refresh(group, label(row) + ' is now ' + (rows.indexOf(row)+1) + ' of ' + rows.length + '.');
                const button = action(row,direction);
                (button.disabled ? edit : button).focus();
            };
        }
        action(row,'remove').onclick = () => {
            row.remove();
            refresh(group, label(row) + ' removed.');
            form.querySelector('[data-add="' + group + '"]').focus();
        };
        row.oninput = () => refresh(group, 'Menu changed.');
        if (!entry.target) {
            refresh(group, 'Link added.');
            edit.click();
        }
    }

    for (const group of groups) {
        initial[group].forEach(entry => add(group,entry));
        refresh(group);
        form.querySelector('[data-add="' + group + '"]').onclick = () => add(group);
    }
    const suggested = @js($embedded ?? false) ? null : new URL(location.href).searchParams.get('page');
    if (suggested && /^[1-9][0-9]*$/.test(suggested)) {
        const choice = @js($choices).find(item => item.id === suggested);
        if (choice && initial.header.length < limit && !groups.some(group => initial[group].some(item => item.target === suggested && !item.hidden))) {
            add('header', {target: choice.id, label: choice.title});
            refresh('header', 'Added ' + choice.title + ' to the header preview.');
        }
    }
    const widths = form.querySelectorAll('[data-width]');
    for (const button of widths) button.onclick = () => {
        document.getElementById('preview').classList.toggle('max-w-sm', button.dataset.width === 'phone');
        widths.forEach(item => item.setAttribute('aria-pressed', String(item === button)));
    };
    form.noValidate = true;
    form.onsubmit = async event => {
        event.preventDefault();
        if (publish.disabled) return;
        const body = {revision: @js($revision)};
        for (const group of groups) body[group] = Array.from(list(group).children, row => {
            const target = input(row,'target').value;
            return {target, label: input(row,'label').value, hidden: input(row,'hidden').checked,
                url: target === 'external' ? input(row,'url').value : null};
        });
        form.inert = true;
        error.textContent = '';
        try {
            const result = await fetch(form.action, {
                method: 'PUT', body: JSON.stringify(body),
                headers: {'Content-Type':'application/json', 'Accept':'application/json', 'X-CSRF-TOKEN':form.elements._token.value},
            });
            const data = await result.json();
            if (result.ok && data.published) {
                dirty = false;
                location.reload();
                return;
            }
            error.textContent = result.status === 422 ? Object.values(data.errors).flat().join(' ') :
                'Could not publish. Check your sign-in and try again.';
        } catch {
            error.textContent = 'Could not confirm publication. Check the live menus before trying again.';
        }
        form.inert = false;
        error.focus();
    };
})();
</script>
