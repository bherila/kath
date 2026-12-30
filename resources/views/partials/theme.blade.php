    {{-- Runs before the page is drawn, so a dark-mode visitor never sees a white flash. --}}
    <script @cspNonce>
        (function () {
            var media = window.matchMedia('(prefers-color-scheme: dark)');
            window.siteTheme = {
                read: function () { try { return localStorage.getItem('theme') || 'system'; } catch (e) { return 'system'; } },
                apply: function () {
                    var theme = window.siteTheme.read();
                    document.documentElement.classList.toggle('dark', theme === 'dark' || (theme === 'system' && media.matches));
                },
            };
            window.siteTheme.apply();
            media.addEventListener('change', window.siteTheme.apply);
        })();
    </script>
