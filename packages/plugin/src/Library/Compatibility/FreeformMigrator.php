<?php

namespace Solspace\Freeform\Library\Compatibility;

use CraftCms\Cms\Database\Migrator;

/**
 * Resolves namespaced Freeform migration classes for Craft 6's native migrator.
 */
class FreeformMigrator extends Migrator
{
    #[\Override]
    public function resolve($file)
    {
        $class = $this->getMigrationClass($file);
        if (str_starts_with($class, 'Solspace\Freeform\migrations\\') && class_exists($class)) {
            return app()->make($class);
        }

        return parent::resolve($file);
    }

    #[\Override]
    protected function resolvePath(string $path)
    {
        $class = $this->getMigrationClass($this->getMigrationName($path));
        if (str_starts_with($class, 'Solspace\Freeform\migrations\\')) {
            $this->files->requireOnce($path);

            return app()->make($class);
        }

        return parent::resolvePath($path);
    }

    #[\Override]
    protected function getMigrationClass(string $migrationName): string
    {
        if (preg_match('/^m\d{6}_\d{6}_/', $migrationName)) {
            return 'Solspace\Freeform\migrations\\'.$migrationName;
        }

        return parent::getMigrationClass($migrationName);
    }
}
