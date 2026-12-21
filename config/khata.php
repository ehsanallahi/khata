<?php

declare(strict_types=1);

return [

    /*
    | Where private documents live. Both default to the private local disk
    | (storage/app/private, outside the web root); point them at an S3-style
    | disk in production (FR-4.3, §6).
    */

    'documents_disk' => env('KHATA_DOCUMENTS_DISK', 'local'),

    'attachments_disk' => env('KHATA_ATTACHMENTS_DISK', 'local'),

    /*
    | Minutes a signed download link stays valid.
    */

    'signed_url_minutes' => 10,

    /*
    | FR-8.3 scheduled exchange-rate fetch. Off by default: rates are then
    | entered by hand. Set KHATA_RATES_PROVIDER=frankfurter to fetch ECB
    | reference rates daily (rates:fetch); a recorded rate is never replaced.
    */

    /*
    | Proxies whose X-Forwarded-* headers are trusted: "*" behind a platform
    | proxy such as Render's, where the app is reachable only through the
    | proxy; empty when nginx serves the app directly (DEPLOY.md). Without it
    | a proxied app sees plain HTTP and every visitor shares one IP, which
    | the login rate limit would then apply to everyone at once.
    */

    /*
    | Public demo mode (docs/DEPLOY-RENDER-FREE.md): the sign-in page lists
    | the demo logins, and passwords cannot be changed, so one visitor
    | cannot lock the others out. Never set it on a real installation.
    */

    'demo' => (bool) env('KHATA_DEMO', false),

    'trusted_proxies' => env('TRUSTED_PROXIES') ?: null,

    'rates' => [
        'provider' => env('KHATA_RATES_PROVIDER') ?: null,
        'frankfurter_url' => env('KHATA_FRANKFURTER_URL', 'https://api.frankfurter.app'),
    ],

];
