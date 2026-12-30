<?php

return [
    'enabled' => env('CMS_MCP_ENABLED', false),
    'writes' => env('CMS_MCP_WRITES_ENABLED', false),
    'publish' => env('CMS_MCP_PUBLISH_ENABLED', false),
    'origins' => array_values(array_filter(array_map('trim', explode(',', (string) env('CMS_MCP_ORIGINS', ''))))),
    // Optional additional registrations keyed by exact, canonical resource URI.
    'resources' => json_decode((string) env('CMS_MCP_RESOURCES', '{}'), true) ?? [],
];
