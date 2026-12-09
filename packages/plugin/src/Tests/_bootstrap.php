<?php

use Composer\Autoload\ClassLoader;
use CraftCms\Yii2Adapter\ClassAliases;

echo "Freeform: Unit Test Suite\n";

$defaultAutoload = __DIR__.'/../../../../vendor/autoload.php';
$envAutoload = getenv('FREEFORM_TEST_AUTOLOAD');
$autoloadPath = $defaultAutoload;

if (\is_string($envAutoload) && '' !== trim($envAutoload)) {
    $trimmedAutoload = trim($envAutoload);
    if (is_file($trimmedAutoload)) {
        $autoloadPath = $trimmedAutoload;
    } elseif (\in_array(strtolower($trimmedAutoload), ['1', 'true', 'yes', 'on'], true)) {
        foreach ([
            '/var/www/html/vendor/autoload.php',
            \dirname(__DIR__, 5).'/vendor/autoload.php',
            \dirname(__DIR__, 6).'/vendor/autoload.php',
            \dirname(__DIR__, 6).'/dev/craft-6/vendor/autoload.php',
        ] as $candidateAutoload) {
            if (is_file($candidateAutoload)) {
                $autoloadPath = $candidateAutoload;
                break;
            }
        }
    }
}

require_once $autoloadPath;

// An external Craft install can point its Freeform dependency at a different worktree.
$checkoutLoader = new ClassLoader();
$checkoutLoader->addPsr4('Solspace\\Freeform\\', dirname(__DIR__));
$checkoutLoader->addPsr4('Solspace\\Freeform\\migrations\\', dirname(__DIR__, 2).'/migrations');
$checkoutLoader->register(true);

if (class_exists(ClassAliases::class)) {
    (new ClassAliases())->register();
}

if (!class_exists(Craft::class)) {
    class Craft
    {
        public static $app;

        public static $container;

        public static function error($message, $method = null): void
        {
            // Unit tests verify the failed operation's state directly.
        }

        public static function createObject($type, array $params = [])
        {
            return Yii::createObject($type, $params);
        }

        public static function t($category, $string, $variables = [], $language = null)
        {
            return $string;
        }
    }
}

if (!class_exists(Yii::class)) {
    $vendorYii = \dirname($autoloadPath).'/yiisoft/yii2/Yii.php';
    require_once is_file($vendorYii) ? $vendorYii : __DIR__.'/../../../../vendor/yiisoft/yii2/Yii.php';
}

// Default Craft 6 (Laravel) container for every test so facades, `request()`,
// `app()->getLocale()` etc. resolve without the full Craft app. Tests that need
// more (database, stubbed services) use `UsesCraft6Container`, which rebuilds it.
// When PHPUnit runs via the Craft site vendor, Freeform's autoload-dev is absent —
// load Tests\Helpers explicitly.
foreach ([
    'LegacyServiceProxy.php',
    'LegacyCacheProxy.php',
    'LegacyAuthManager.php',
    'LegacyProjectConfigProxy.php',
    'LegacyIdentity.php',
    'BridgeRequest.php',
    'BridgeApplication.php',
    'LegacyCraftAppBridge.php',
] as $helper) {
    require_once __DIR__.'/Helpers/'.$helper;
}
Solspace\Freeform\Tests\Helpers\LegacyCraftAppBridge::install();
