<?php

namespace Solspace\Freeform\Console\Commands\Concerns;

use Solspace\Freeform\Commands\DatabaseController;
use Solspace\Freeform\Library\Database\DatabaseIntegrity;
use Solspace\Freeform\Library\Database\ForeignKeyRepair;
use Solspace\Freeform\Library\Database\IntegrityScan;
use Solspace\Freeform\Library\Database\OrphanCleanup;

/**
 * Craft 6 controller for Yii {@see DatabaseController} factory methods.
 *
 * scanners use Illuminate Schema/DB (no YiiConnection inject).
 */
trait CreatesDatabaseTools
{
    protected function createRepair(): ForeignKeyRepair
    {
        return new ForeignKeyRepair();
    }

    protected function createCleanup(): OrphanCleanup
    {
        return new OrphanCleanup();
    }

    protected function createIntegrity(): DatabaseIntegrity
    {
        return new DatabaseIntegrity();
    }

    protected function createScan(): IntegrityScan
    {
        return new IntegrityScan();
    }
}
