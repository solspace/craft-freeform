<?php

namespace Solspace\Freeform\Library\Compatibility;

use CraftCms\Cms\Database\MigrationRepository;
use CraftCms\Cms\Database\Migrator;
use CraftCms\Cms\Database\Table;
use Illuminate\Database\Migrations\MigrationRepositoryInterface;

/**
 * Craft CMS 6 migration integration for Freeform.
 */
trait Craft6PluginTrait
{
    public function getMigrator(): Migrator
    {
        if (isset($this->migrator)) {
            return $this->migrator;
        }

        if (!$this->app->bound(FreeformMigrator::class)) {
            $this->app
                ->when(FreeformMigrator::class)
                ->needs(MigrationRepositoryInterface::class)
                ->give(fn () => $this->app->make(MigrationRepository::class, ['table' => Table::MIGRATIONS]))
            ;

            $this->app->singleton(FreeformMigrator::class, FreeformMigrator::class);
        }

        return $this->migrator = $this->app
            ->make(FreeformMigrator::class)
            ->track("plugin:{$this->handle}")
            ->setPaths([$this->getMigrationsPath()])
        ;
    }

    protected function wrapCraftMigrationObject(object $migration): object
    {
        return $migration;
    }
}
