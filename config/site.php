<?php

/*
 * Everything that makes this site Katherine's rather than another one.
 * The accent colors are in resources/css/app.css.
 */

return [

    'name' => 'Katherine Herila',

    'tagline' => 'Trip reports from 14ers, trail runs, backpacking, skiing and adventure travel.',

    // Slug => name, in menu order. The slug is the page address, e.g. /skiing.
    // Posts store the slug, so rename the name freely but leave the slug alone.
    'categories' => [
        '14ers' => '14ers',
        'trail-running' => 'Trail running',
        'backpacking' => 'Backpacking',
        'skiing' => 'Skiing',
        'adventure-travel' => 'Adventure travel',
    ],

    'wedding_url' => 'https://wedding.higham.net/events',

    // Account IDs from the sign-in provider, separated by commas. Nobody can sign
    // in while this is empty. Someone who is refused is shown their own ID.
    'editors' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('SITE_EDITORS', '')),
    ))),

];
