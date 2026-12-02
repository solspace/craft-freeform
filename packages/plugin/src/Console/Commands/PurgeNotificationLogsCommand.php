<?php

namespace Solspace\Freeform\Console\Commands;

use CraftCms\Cms\Console\CraftCommand;
use Illuminate\Console\Command;
use Solspace\Freeform\Commands\PurgeController;
use Solspace\Freeform\Freeform;

/**
 * Craft 6 controller for Yii {@see PurgeController::actionNotificationLogs()}.
 */
class PurgeNotificationLogsCommand extends Command
{
    use CraftCommand;

    protected $signature = 'freeform:purge:notification-logs';

    protected $description = 'Removes Freeform notification logs older than 8 days.';

    protected $aliases = ['freeform/purge/notification-logs'];

    public function handle(): int
    {
        $this->info('Purging notification logs which are at least 8 days old...');

        Freeform::getInstance()->digest->purgeNotificationLogs();

        return self::SUCCESS;
    }
}
