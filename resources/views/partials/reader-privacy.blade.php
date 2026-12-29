<details class="w-full max-w-2xl">
    <summary class="cursor-pointer py-2 hover:underline">Privacy and reader counts</summary>
    <div class="space-y-3 pb-3">
        <p>We count public page views to learn which stories readers enjoy. These counts use the page request itself. The counters store no IP addresses, browsing histories, query strings or referrers. We keep daily totals for one year.</p>
        <p>With your permission, a random 30-day cookie helps estimate how many browsers read the site and each story per day. This is optional. We keep statistical estimates without saving the cookie value. Day-specific working data is cleared after the day ends. Turning this off deletes the cookie and leaves past totals unchanged.</p>
        <p>Do Not Track and Global Privacy Control disable browser estimates. Anonymous views still count. Hosting and network providers may keep separate request logs.</p>
        <label hidden id="reader-choice" class="font-medium text-foreground">
            <input type="checkbox" id="count-readers" autocomplete="off" aria-describedby="reader-status">
            Include this browser in daily estimates
        </label>
        <p id="reader-status" role="status">Browser estimates are off by default. JavaScript is needed to change this setting.</p>
    </div>
</details>
<script @cspNonce>
    (() => {
        const toggle = document.getElementById('count-readers');
        const status = document.getElementById('reader-status');
        const prefix = @js(\App\Http\Middleware\CountPageViews::COOKIE).'=';
        function refresh(change = false) {
            const enable = toggle.checked;
            toggle.disabled = true;
            toggle.checked = false;
            const blocked = navigator.globalPrivacyControl === true || navigator.doNotTrack === '1' || window.doNotTrack === '1';
            try {
                if (blocked) {
                    status.textContent = 'Off because of your browser’s privacy signal. Clear site data to remove any previous cookie.';
                    return;
                }
                if (change) {
                    document.cookie = prefix + (enable ? crypto.randomUUID() : '') +
                        '; Path=/; Secure; SameSite=Lax; Max-Age=' + (enable ? 2592000 : 0);
                }
                const active = document.cookie.split(';').some(item => item.trim().startsWith(prefix));
                toggle.checked = active;
                toggle.disabled = false;
                status.textContent = change && active !== enable ? 'Your browser could not save this choice.' :
                    active ? 'On for this browser. Uncheck to remove the cookie.' : 'Off. Only anonymous views count.';
            } catch {
                status.textContent = 'This browser cannot change the preference. Clear site data to remove any previous cookie.';
            }
        }
        toggle.addEventListener('change', () => refresh(true));
        window.addEventListener('pageshow', () => refresh());
        window.addEventListener('focus', () => refresh());
        refresh();
        document.getElementById('reader-choice').hidden = false;
    })();
</script>
