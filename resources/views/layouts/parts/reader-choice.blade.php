<script @cspNonce>
    (() => {
        const blocks = Array.from(document.querySelectorAll('[data-privacy-choices]'), (block, i) => {
            const status = block.querySelector('[role=status]');
            const toggle = block.querySelector('input');
            status.id = 'reader-status-' + i;
            toggle.setAttribute('aria-describedby', status.id);
            toggle.addEventListener('change', () => refresh(toggle.checked));
            block.querySelector('label').hidden = false;
            return { status, toggle };
        });
        if (!blocks.length) return;
        const prefix = @js(\App\Http\Middleware\CountPageViews::COOKIE.'=');
        const show = (text, on = false, locked = true) => {
            for (const { status, toggle } of blocks) {
                status.textContent = text;
                toggle.checked = on;
                toggle.disabled = locked;
            }
        };
        function refresh(choice) {
            if (navigator.globalPrivacyControl === true || navigator.doNotTrack === '1' || window.doNotTrack === '1') {
                show('Off because of your browser’s privacy signal. Clear site data to remove any previous cookie.');
                return;
            }
            try {
                if (choice !== undefined) {
                    document.cookie = prefix + (choice ? crypto.randomUUID() : '') +
                        '; Path=/; Secure; SameSite=Lax; Max-Age=' + (choice ? 2592000 : 0);
                }
                const active = document.cookie.split(';').some(item => item.trim().startsWith(prefix));
                show(choice !== undefined && active !== choice ? 'Your browser could not save this choice.' :
                    active ? 'On for this browser. Uncheck to remove the cookie.' : 'Off. Only anonymous views count.', active, false);
            } catch {
                show('This browser cannot change the preference. Clear site data to remove any previous cookie.');
            }
        }
        window.addEventListener('pageshow', () => refresh());
        window.addEventListener('focus', () => refresh());
        refresh();
    })();
</script>
