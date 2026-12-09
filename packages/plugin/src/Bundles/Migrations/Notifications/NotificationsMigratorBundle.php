<?php

namespace Solspace\Freeform\Bundles\Migrations\Notifications;

use Solspace\Freeform\Library\Bundles\FeatureBundle;

class NotificationsMigratorBundle extends FeatureBundle
{
    public function __construct()
    {
        if (!app()->bound(NotificationsMigrator::class)) {
            app()->singleton(NotificationsMigrator::class);
        }
    }
}
