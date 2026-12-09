<?php

use Solspace\Freeform\Http\Controllers\Cp\NativeCpRoutes;

/*
 * Spam CP HTML + allow/delete/block-ip have native twins under NativeCpRoutes.
 * spam review + set-status are also native (`spam-submissions/review|set-status`).
 * Skipped when FREEFORM_NATIVE_CP=1 so Laravel serves the URLs.
 */
if (NativeCpRoutes::isEnabled()) {
    return [];
}

return [
    'freeform/spam' => 'freeform/spam-submissions/index',
    'freeform/spam/allow' => 'freeform/spam-submissions/allow',
    'freeform/spam/delete' => 'freeform/spam-submissions/delete',
    'freeform/spam/<id:\d+>' => 'freeform/spam-submissions/edit',
    'freeform/spam/<formHandle:[a-zA-Z0-9\-_]+>' => 'freeform/spam-submissions/index',
    'freeform/spam/block-ip-address' => 'freeform/spam-submissions/block-ip-address',
];
