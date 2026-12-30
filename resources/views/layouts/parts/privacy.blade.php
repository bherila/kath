{{-- A design can show this more than once. reader-choice.blade.php runs every copy. --}}
@php($open = $node['open'] ?? false)
<{{ $open ? 'section' : 'details' }} class="basis-full" data-privacy-choices @if ($open) aria-label="Privacy choices" @endif>
    @if ($open)
        <h2 class="text-xl font-semibold text-ui-heading">Privacy choices</h2>
    @else
        <summary class="cursor-pointer py-2 hover:underline">Privacy choices</summary>
    @endif
    <div class="max-w-2xl space-y-3 {{ $open ? 'pt-3' : 'pb-3' }}">
        <p>We count public page views to learn which stories readers enjoy. We group daily counts by page and the approximate country and city Cloudflare estimates from your network address. A count can be as low as one. This happens even when browser estimates are off. The counters store no IP addresses, browsing histories, query strings or referrers. We keep daily totals for one year.</p>
        <p>With your permission, a random 30-day cookie helps estimate how many browsers read the site and each story per day. This is optional. We keep statistical estimates without saving the cookie value. Day-specific working data is cleared after the day ends. Turning this off deletes the cookie and leaves past totals unchanged.</p>
        <p>Do Not Track and Global Privacy Control disable browser estimates. Anonymous views still count. Maps load from OpenTopoMap, which receives your IP address. Hosting and network providers may keep separate request logs.</p>
        <label hidden class="flex min-h-11 items-center gap-2 font-medium text-foreground">
            <input type="checkbox" class="size-4 accent-primary" autocomplete="off">
            Include this browser in daily estimates
        </label>
        <p role="status">Browser estimates are off by default. JavaScript is needed to change this setting.</p>
    </div>
</{{ $open ? 'section' : 'details' }}>
