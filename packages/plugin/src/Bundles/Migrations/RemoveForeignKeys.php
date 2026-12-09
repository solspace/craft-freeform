<?php

namespace Solspace\Freeform\Bundles\Migrations;

use CraftCms\Cms\Plugin\Events\PluginUninstalling;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Database\SoftSchema;

class RemoveForeignKeys extends FeatureBundle
{
    public function __construct()
    {
        Event::listen(PluginUninstalling::class, [$this, 'handleRemoveForeignKeys']);
    }

    public function handleRemoveForeignKeys(PluginUninstalling $event): void
    {
        if ($event->plugin !== Freeform::getInstance()) {
            return;
        }

        $prefix = Schema::getConnection()->getTablePrefix();
        $driver = Schema::getConnection()->getDriverName();

        foreach (SoftSchema::tableNames() as $table) {
            if (!str_starts_with($table, $prefix.'freeform_')) {
                continue;
            }
            $soft = substr($table, \strlen($prefix));

            try {
                $foreignKeys = Schema::getForeignKeys($soft);
            } catch (\Throwable) {
                continue;
            }

            foreach ($foreignKeys as $foreignKey) {
                $name = $foreignKey['name'] ?? null;
                $columns = $foreignKey['columns'] ?? [];
                if (!$name && !$columns) {
                    continue;
                }

                try {
                    Schema::table($soft, static function ($blueprint) use ($driver, $name, $columns) {
                        if ('sqlite' !== $driver && $name) {
                            $blueprint->dropForeign($name);
                        } elseif ($columns) {
                            $blueprint->dropForeign($columns);
                        }
                    });
                } catch (\Exception) {
                }
            }
        }
    }
}
