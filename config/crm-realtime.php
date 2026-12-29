<?php

return [
    'enabled' => env('CRM_REALTIME_ENABLED', false),
    // For HTTPS / LAN clients configure an explicit, externally reachable WSS endpoint.
    'client_host' => env('REVERB_CLIENT_HOST'),
    'client_port' => env('REVERB_CLIENT_PORT'),
    'client_scheme' => env('REVERB_CLIENT_SCHEME'),
];
