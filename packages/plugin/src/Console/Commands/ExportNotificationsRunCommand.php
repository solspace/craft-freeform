<?php

namespace Solspace\Freeform\Console\Commands;

use CraftCms\Cms\Console\CraftCommand;
use Illuminate\Console\Command;
use Solspace\Freeform\Bundles\Notifications\Export\ExportNotifications;
use Solspace\Freeform\Bundles\Notifications\Providers\NotificationLoggerProvider;
use Solspace\Freeform\Commands\ExportNotificationsController;

/**
 * Craft 6 controller for Yii {@see ExportNotificationsController::actionRun()}.
 *
 * Configure to run every minute so custom cron schedules are evaluated on time:
 * `* * * * * php /path/to/craft freeform/export-notifications/run`
 */
class ExportNotificationsRunCommand extends Command
{
    use CraftCommand;

    protected $signature = 'freeform:export-notifications:run';

    protected $description = 'Processes enabled export notifications that are due.';

    protected $aliases = ['freeform/export-notifications/run'];

    public function handle(): int
    {
        (new ExportNotifications(app(NotificationLoggerProvider::class)))
            ->handleNotificationsWithCustomCronSchedule()
        ;

        return self::SUCCESS;
    }
}
