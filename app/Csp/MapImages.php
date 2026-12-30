<?php

namespace App\Csp;

use App\Models\Upload;
use Spatie\Csp\Directive;
use Spatie\Csp\Policy;
use Spatie\Csp\Preset;

/**
 * The service that draws the maps under GPX tracks. Its address is also in resources/js/track/map.ts.
 *
 * Leaflet blanks an unfinished map image with an embedded one, which the policy still
 * blocks. The browser console mentions it, and nothing is missing from the map.
 */
class MapImages implements Preset
{
    public function configure(Policy $policy): void
    {
        if (request()->is('offline.html')) {
            // The reader creates temporary image URLs from its local photo copies.
            $policy->add(Directive::IMG, 'blob:');
        }
        if (config('filesystems.media_delivery') === 'redirect') {
            $origin = config('filesystems.media_public_origin');
            if (! $origin && config('filesystems.disks.uploads.driver') === 's3') {
                $origin = 'https://'.parse_url(Upload::disk()->url('example'), PHP_URL_HOST);
            }
            if (is_string($origin) && preg_match('~^https://[a-z0-9.-]+$~Di', $origin)) {
                $policy->add(Directive::IMG, $origin);
                $policy->add(Directive::CONNECT, $origin);
            }
        }
        $policy->add(Directive::IMG, 'https://tile.opentopomap.org');
    }
}
