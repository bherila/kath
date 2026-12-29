<?php

namespace App\Csp;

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
        $policy->add(Directive::IMG, 'https://tile.opentopomap.org');
    }
}
