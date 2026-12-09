<?php

use Solspace\Freeform\Http\Controllers\Cp\NativeCpRoutes;

/*
 * Notifications db→file migrate. Native twin: NotificationsMigrationController.
 * Skipped when FREEFORM_NATIVE_CP=1 (also listed in RoutingBundle::NATIVE_CP_COVERED_FILES).
 *; FREEFORM_NATIVE_CP=0 needs git restore.
 */
if (NativeCpRoutes::isEnabled()) {
    return [];
}

return [
    'freeform/migrate/notifications/db-to-file' => 'freeform/migrations/notifications/db-to-file',
];
