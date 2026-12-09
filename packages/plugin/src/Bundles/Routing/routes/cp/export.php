<?php

use Solspace\Freeform\Http\Controllers\Cp\NativeCpRoutes;

/**
 * Export profile / notification pages + mutations + quick-export have native twins.
 */
$rules = [];

if (!NativeCpRoutes::isEnabled()) {
    $rules['freeform/export/export-dialogue'] = 'freeform/export/quick-export/export-dialogue';
    $rules['freeform/export/quick-export'] = 'freeform/export/quick-export/index';
    $rules['freeform/export/profiles/delete'] = 'freeform/export/profiles/delete';
    $rules['freeform/export/notifications/delete'] = 'freeform/export/notifications/delete';
    $rules['freeform/export/profiles'] = 'freeform/export/profiles/index';
    $rules['freeform/export/profiles/new/<formHandle:[0-9a-zA-Z_\-]+>'] = 'freeform/export/profiles/create';
    $rules['freeform/export/profiles/<id:\d+>'] = 'freeform/export/profiles/edit';
    $rules['freeform/export/notifications'] = 'freeform/export/notifications/index';
    $rules['freeform/export/notifications/new'] = 'freeform/export/notifications/create';
    $rules['freeform/export/notifications/<id:\d+>'] = 'freeform/export/notifications/edit';
}

return $rules;
