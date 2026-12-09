<?php

namespace Solspace\Freeform\Tests\Helpers;

use Illuminate\Foundation\Application;

/**
 * Laravel application whose console/locale state follows the fake `Craft::$app` when a test provides one.
 *
 * @see LegacyCraftAppBridge
 */
class BridgeApplication extends Application
{
    public function runningInConsole(): bool
    {
        $request = LegacyCraftAppBridge::legacy('request');
        if (\is_object($request)) {
            if (method_exists($request, 'getIsConsoleRequest')) {
                return (bool) $request->getIsConsoleRequest();
            }

            if (isset($request->isConsoleRequest)) {
                return (bool) $request->isConsoleRequest;
            }
        }

        return parent::runningInConsole();
    }

    public function getLocale(): string
    {
        $language = LegacyCraftAppBridge::legacy('language');

        return \is_string($language) && '' !== $language ? $language : (string) ($this['config']->get('app.locale') ?? 'en');
    }

    public function setLocale($locale): void
    {
        $this['config']->set('app.locale', $locale);

        $craft = \Craft::$app ?? null;
        if (\is_object($craft) && property_exists($craft, 'language')) {
            $craft->language = $locale;
        }

        if ($this->bound('translator')) {
            $this['translator']->setLocale($locale);
        }
    }
}
