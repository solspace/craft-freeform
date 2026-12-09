<?php

use Solspace\Freeform\Http\Controllers\Cp\NativeCpRoutes;

/*
 * Activity pages + mutations have native twins under NativeCpRoutes.
 * Skipped when FREEFORM_NATIVE_CP=1 so Laravel serves the URLs.
 */
if (NativeCpRoutes::isEnabled()) {
    return [];
}

return [
    'freeform/activity' => 'freeform/activity/index',
    'freeform/activity/export' => 'freeform/activity/export',
    'freeform/settings/activity' => 'freeform/activity/settings',
];
