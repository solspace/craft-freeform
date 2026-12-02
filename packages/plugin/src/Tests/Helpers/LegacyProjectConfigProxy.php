<?php

namespace Solspace\Freeform\Tests\Helpers;

/**
 * Project config stand-in: reads from the fake `Craft::$app->projectConfig`, and answers
 * the system time zone lookup from the fake `Craft::$app->getTimeZone()`.
 *
 * @see LegacyCraftAppBridge
 */
class LegacyProjectConfigProxy extends LegacyServiceProxy
{
    public function __construct()
    {
        parent::__construct('projectConfig');
    }

    public function __call(string $method, array $arguments): mixed
    {
        if (!\is_object(LegacyCraftAppBridge::legacy('projectConfig'))) {
            if ('get' === $method && 'system.timeZone' === ($arguments[0] ?? null)) {
                return LegacyCraftAppBridge::legacy('timeZone');
            }

            return null;
        }

        return parent::__call($method, $arguments);
    }
}
