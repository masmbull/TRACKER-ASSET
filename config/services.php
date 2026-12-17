<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Microsoft Entra ID / Microsoft 365 SSO (PRD §12, §38).
    // Enabled only when ENTRA_ENABLED=true; otherwise local auth is used.
    'entra' => [
        'enabled' => env('ENTRA_ENABLED', false),
        'client_id' => env('ENTRA_CLIENT_ID'),
        'client_secret' => env('ENTRA_CLIENT_SECRET'),
        'tenant_id' => env('ENTRA_TENANT_ID', 'common'),
        'redirect' => env('ENTRA_REDIRECT_URI'),

        // Employee directory search (PRD §39). Separate from `enabled` on
        // purpose: an installation can use Entra purely for sign-in and keep its
        // user list local, and turning this on requires the User.Read.All
        // application permission plus admin consent in the tenant. Offering a
        // search box that 403s on every keystroke helps nobody.
        'directory' => env('ENTRA_DIRECTORY', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Admin service monitor
    |--------------------------------------------------------------------------
    |
    | The health-endpoint probe makes a real HTTP request to APP_URL, which is
    | the right behaviour in production: an endpoint that answers internally but
    | is unreachable from outside is still broken. In the test suite it is the
    | wrong behaviour, because it makes "everything healthy" depend on whether
    | the developer happens to have a dev server running. Disabled there so the
    | suite measures this code rather than the workstation.
    |
    | In a Docker deployment where the app runs as php-fpm without its own HTTP
    | front-end, APP_URL resolves to a port nothing is listening on inside the
    | container. Override SERVICES_PROBE_HEALTH_ENDPOINT_URL to point at the
    | nginx container (or skip the check outright with
    | SERVICES_PROBE_HEALTH_ENDPOINT=false) rather than silently reporting a
    | healthy public site as down.
    |
    */
    'probe_health_endpoint' => env('SERVICES_PROBE_HEALTH_ENDPOINT', true),
    'probe_health_endpoint_url' => env('SERVICES_PROBE_HEALTH_ENDPOINT_URL'),

    'internal' => [
        'script_token' => env('INTERNAL_SCRIPT_TOKEN'),
    ],

    // Remote dropdown. Only MeshCentral needs a server address; RustDesk uses
    // its own registered protocol handler and UltraViewer reads live credentials
    // through the agent. Keep this URL non-secret - it is a browser address,
    // never a token or an encryption key.
    'remote' => [
        'meshcentral_url' => env('MESHCENTRAL_URL'),

        // Shared HMAC secret between this app and the Rust signaling gateway
        // (REMOTE_GATEWAY_SECRET). Tokens are short-lived and signed with it;
        // the gateway refuses anything else. The Windows engine never holds
        // this secret — it only forwards a short-lived engine token. Never a
        // browser-visible value.
        'gateway_secret' => env('REMOTE_GATEWAY_SECRET'),

        // WebSocket base URL the browser viewer connects to. Defaults to the
        // app's own origin under /ws, which nginx proxies to the gateway.
        'gateway_ws_url' => env('REMOTE_GATEWAY_WS_URL'),
    ],
];
