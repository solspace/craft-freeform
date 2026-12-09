<?php

namespace Solspace\Freeform\Bundles\Mcp;

use CraftCms\Cms\Database\Table;
use CraftCms\Cms\ProjectConfig\ProjectConfig;
use CraftCms\Cms\Support\Str;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class SecurityPolicy
{
    public static function requiresDestructiveConfirmation(): bool
    {
        return self::read('requireMcpDestructiveConfirmation', true);
    }

    public static function allowsSubmissionValues(): bool
    {
        return self::read('allowMcpSubmissionValues', false);
    }

    private static function read(string $setting, bool $default): bool
    {
        $config = config('craft.freeform', []);
        if (\is_array($config) && \array_key_exists($setting, $config)) {
            return \is_bool($config[$setting]) ? $config[$setting] : $default;
        }

        // Craft caches the plugin model and applied project config in long-running MCP servers.
        // Read the applied setting from the primary database so changes take effect between calls.
        try {
            $value = DB::table(Table::PROJECTCONFIG)->useWritePdo()
                ->where('path', ProjectConfig::PATH_PLUGINS.'.freeform.settings.'.$setting)
                ->value('value')
            ;
            $value = \is_string($value) ? Str::decdec($value) : $value;
        } catch (QueryException) {
            Log::warning('Could not read the saved Freeform MCP security setting. Using the restricted default.');

            return $default;
        }

        return match ($value) {
            'true' => true,
            'false' => false,
            default => $default,
        };
    }
}
