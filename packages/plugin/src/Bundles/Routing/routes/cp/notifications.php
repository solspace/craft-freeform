<?php

use Solspace\Freeform\Http\Controllers\Cp\NativeCpRoutes;

/**
 * Notification template pages + mutations + sender dialogue/send have native twins.
 */
$rules = [];

if (!NativeCpRoutes::isEnabled()) {
    $rules['freeform/notifications/send-notification-dialogue'] = 'freeform/notifications/sender/dialogue';
    $rules['freeform/notifications/send-notification'] = 'freeform/notifications/sender/send';
    $rules['freeform/notifications/files/save'] = 'freeform/notifications/files/save';
    $rules['freeform/notifications/files/delete'] = 'freeform/notifications/files/delete';
    $rules['freeform/notifications/files/duplicate'] = 'freeform/notifications/files/duplicate';
    $rules['freeform/notifications/database/save'] = 'freeform/notifications/database/save';
    $rules['freeform/notifications/database/delete'] = 'freeform/notifications/database/delete';
    $rules['freeform/notifications/database/duplicate'] = 'freeform/notifications/database/duplicate';
    $rules['freeform/notifications/wrappers/delete'] = 'freeform/notifications/wrappers/delete';
    $rules['freeform/notifications/wrappers/duplicate'] = 'freeform/notifications/wrappers/duplicate';
    $rules['freeform/notifications'] = 'freeform/notifications/files/redirect-to-nav';
    $rules['freeform/notifications/files'] = 'freeform/notifications/files';
    $rules['freeform/notifications/files/new'] = 'freeform/notifications/files/create';
    $rules['freeform/notifications/files/<id:[^\/]+>'] = 'freeform/notifications/files/edit';
    $rules['freeform/notifications/database'] = 'freeform/notifications/database';
    $rules['freeform/notifications/database/new'] = 'freeform/notifications/database/create';
    $rules['freeform/notifications/database/<id:\d+>'] = 'freeform/notifications/database/edit';
    $rules['freeform/notifications/wrappers'] = 'freeform/notifications/wrappers';
    $rules['freeform/notifications/wrappers/new'] = 'freeform/notifications/wrappers/create';
    $rules['freeform/notifications/wrappers/<id:\d+>'] = 'freeform/notifications/wrappers/edit';
}

return $rules;
