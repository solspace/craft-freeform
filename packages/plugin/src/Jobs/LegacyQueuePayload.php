<?php

namespace Solspace\Freeform\Jobs;

/**
 * Converts Laravel jobs enqueued through the Craft Yii2 adapter.
 */
final class LegacyQueuePayload
{
    private const WRAPPER = 'craft\queue\LegacyJobWrapper';

    public static function convert(string $json): ?string
    {
        $payload = json_decode($json, true);
        if (($payload['data']['commandName'] ?? null) !== self::WRAPPER) {
            return null;
        }

        // Keep the serialized job state without loading the adapter or invoking __unserialize().
        $command = $payload['data']['command'] ?? null;
        $wrapper = \is_string($command) ? @unserialize($command, ['allowed_classes' => false, 'max_depth' => 256]) : null;
        $properties = (array) $wrapper;
        $job = $properties["\0".self::WRAPPER."\0legacyJob"] ?? null;
        if (($properties['__PHP_Incomplete_Class_Name'] ?? null) !== self::WRAPPER || !$job instanceof \__PHP_Incomplete_Class) {
            throw new \RuntimeException('A legacy queue payload could not be decoded. Inspect that queue entry before removing the adapter.');
        }

        $jobClass = ((array) $job)['__PHP_Incomplete_Class_Name'];
        if (!str_starts_with($jobClass, 'Solspace\Freeform\\')) {
            return null;
        }
        if (!is_subclass_of($jobClass, FreeformJob::class)) {
            throw new \RuntimeException('A legacy Freeform job is unavailable. Inspect that queue entry before removing the adapter.');
        }

        if (($payload['displayName'] ?? null) === self::WRAPPER) {
            $payload['displayName'] = PurgeActivityJob::class === $jobClass ? PurgeActivityJob::DESCRIPTION : $jobClass;
        }
        $payload['data']['commandName'] = $jobClass;
        $payload['data']['command'] = serialize($job);

        return json_encode($payload, \JSON_THROW_ON_ERROR);
    }
}
