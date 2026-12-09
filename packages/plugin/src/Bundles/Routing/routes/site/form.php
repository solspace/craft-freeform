<?php

use Solspace\Freeform\Http\Controllers\Api\NativeApiRoutes;

/*
 * Public site UrlManager rules.
 *
 * When FREEFORM_NATIVE_API is on, submit / validate / queue / embed / resource proxies are
 * remounted natively (`packages/plugin/routes/web.php`); this file returns no rules.
 */
if (NativeApiRoutes::isEnabled()) {
    return [];
}

return [
    'freeform/plugin.js' => 'freeform/resources/plugin-js',
    'freeform/plugin.css' => 'freeform/resources/plugin-css',
    'freeform/embed.js' => 'freeform/resources/embed-js',
    'freeform/embed/<handle:[\w\-]+>' => 'freeform/embed/form',
    'freeform/submit' => 'freeform/submit',
    'freeform/validate' => 'freeform/submit/validate',
    'freeform/queue/ping' => 'freeform/queue/ping',
    'freeform/tokens' => 'freeform/api/tokens',
];
