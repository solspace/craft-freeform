<?php

namespace Solspace\Freeform\Tests\Helpers;

use CraftCms\Cms\Asset\Assets;
use CraftCms\Cms\Asset\Volumes;
use CraftCms\Cms\Config\GeneralConfig;
use CraftCms\Cms\Database\DatabaseServiceProvider;
use CraftCms\Cms\Element\ElementCaches;
use CraftCms\Cms\Element\Elements;
use CraftCms\Cms\Field\Fields;
use CraftCms\Cms\Gql\Gql;
use CraftCms\Cms\Plugin\Plugins;
use CraftCms\Cms\ProjectConfig\ProjectConfig;
use CraftCms\Cms\Site\Sites;
use CraftCms\Cms\Support\Path;
use CraftCms\Cms\Translation\I18N;
use CraftCms\Cms\User\UserPermissions;
use CraftCms\Cms\User\Users;
use CraftCms\Cms\View\TemplateManager;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Contracts\Cookie\QueueingFactory;
use Illuminate\Contracts\Events\Dispatcher as DispatcherContract;
use Illuminate\Cookie\CookieJar;
use Illuminate\Database\Connectors\ConnectionFactory;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Encryption\Encrypter;
use Illuminate\Events\Dispatcher;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Facade;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\View\Engines\EngineResolver;
use Illuminate\View\Factory;
use Illuminate\View\FileViewFinder;
use Psr\Log\AbstractLogger;
use Solspace\Freeform\Freeform;

/**
 * Default Laravel container for unit tests that do not opt into `UsesCraft6Container`.
 *
 * Production code resolves Craft services through Craft 6 facades and helpers
 * (`Sites::…`, `Elements::…`, `request()`, `app()->getLocale()`, `craftAuth()`, …).
 * Many older tests describe their world by assigning a fake `Craft::$app`
 * (`(object) ['sites' => $stub]`). Rather than rewriting every fixture, this bridge
 * binds each facade root to a thin proxy that forwards to the matching member of that
 * fake `Craft::$app` when it exists, so the same stubs keep driving the same behaviour
 * through the native entry points. Tests that need a real container build their own
 * (see `UsesCraft6Container`), which replaces this one entirely.
 */
final class LegacyCraftAppBridge
{
    public static function install(): void
    {
        $app = self::createApplication();
        Container::setInstance($app);
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($app);
    }

    public static function createApplication(): BridgeApplication
    {
        $app = new BridgeApplication(sys_get_temp_dir());

        $app->instance('config', new Repository([
            'app' => ['url' => 'https://example.test', 'key' => str_repeat('x', 32), 'locale' => 'en'],
            'database' => ['default' => 'testing', 'connections' => ['testing' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]],
        ]));
        $events = new Dispatcher($app);
        $app->instance('events', $events);
        $app->instance(DispatcherContract::class, $events);
        $app->instance('request', BridgeRequest::create('/'));
        $app->instance('session', new Store('test', new ArraySessionHandler(120)));
        self::bindMissing($app);

        return $app;
    }

    /**
     * Binds the legacy-aware proxies for every Craft service that has no binding yet.
     */
    public static function bindMissing(Container $app): void
    {
        $bind = static function (string $abstract, object $instance) use ($app): void {
            if (!$app->bound($abstract)) {
                $app->instance($abstract, $instance);
            }
        };

        $collections = ['getAllSites', 'getEditableSites', 'getAllSiteIds', 'getEditableSiteIds', 'getViewableVolumes', 'getAllVolumes'];
        $bind(Sites::class, new LegacyServiceProxy('sites', collections: $collections));
        $bind(Plugins::class, new LegacyServiceProxy('plugins', fallback: new class {
            public function getComposerPluginInfo(): array
            {
                return [];
            }
        }));
        $bind(ProjectConfig::class, new LegacyProjectConfigProxy());
        $bind(Gql::class, new LegacyServiceProxy('gql'));
        $bind('cache', new LegacyCacheProxy());
        $bind(Users::class, new LegacyServiceProxy('users'));
        $bind(UserPermissions::class, new LegacyServiceProxy('userPermissions', collections: ['getPermissionsByUserId']));
        $bind(ElementCaches::class, new LegacyServiceProxy('elements', ['invalidateForElementType' => 'invalidateCachesForElementType']));
        $bind(Fields::class, new LegacyServiceProxy('fields', collections: ['getAllFields']));
        $bind(Elements::class, new LegacyServiceProxy('elements'));
        $bind(Assets::class, new LegacyServiceProxy('assets'));
        $bind(Volumes::class, new LegacyServiceProxy('volumes', collections: $collections));
        $bind(Path::class, new LegacyServiceProxy('path', [
            'siteTemplates' => 'getSiteTemplatesPath',
            'temp' => 'getTempPath',
            'storage' => 'getStoragePath',
        ]));
        $bind(TemplateManager::class, new LegacyServiceProxy('view', [
            'renderTwigString' => 'renderString',
            'renderTemplate' => 'renderTemplate',
        ], limitArguments: 3));
        $bind('auth', new LegacyAuthManager());
        $bind(GeneralConfig::class, new GeneralConfig());
        if (class_exists(I18N::class)) {
            $bind(I18N::class, new class {
                public function translate(string|\Stringable|null $message, array $parameters = [], ?string $category = null, ?string $locale = null): string
                {
                    $text = (string) ($message ?? '');
                    if (!$parameters) {
                        return $text;
                    }
                    $replace = [];
                    foreach ($parameters as $key => $val) {
                        if (\is_scalar($val) || $val instanceof \Stringable) {
                            $replace['{'.$key.'}'] = (string) $val;
                        }
                    }

                    return strtr($text, $replace);
                }
            });
        }
        $bind('log', new class extends AbstractLogger {
            public function log($level, string|\Stringable $message, array $context = []): void {}
        });
        if (class_exists(Factory::class)) {
            $viewFactory = new Factory(
                new EngineResolver(),
                new FileViewFinder(new Filesystem(), []),
                new Dispatcher($app),
            );
            $bind('view', $viewFactory);
            $bind(\Illuminate\Contracts\View\Factory::class, $viewFactory);
        }
        $bind('redirect', new class {
            public function setSession($session): void {}
        });
        if (class_exists(\Illuminate\Validation\Factory::class)) {
            $validatorFactory = new \Illuminate\Validation\Factory(
                new Translator(new ArrayLoader(), 'en'),
                $app
            );
            $bind('validator', $validatorFactory);
            $bind(\Illuminate\Contracts\Validation\Factory::class, $validatorFactory);
        }
        if (class_exists(Translator::class)) {
            $bind('translator', new Translator(new ArrayLoader(), 'en'));
        }
        if (class_exists(Filesystem::class)) {
            $bind('files', new Filesystem());
        }
        if (class_exists(Encrypter::class)) {
            $encrypter = new Encrypter(str_repeat('a', 32), 'AES-256-CBC');
            $bind('encrypter', $encrypter);
            $bind(\Illuminate\Contracts\Encryption\Encrypter::class, $encrypter);
        }
        if (class_exists(\Illuminate\Log\Context\Repository::class) && $app->bound('events')) {
            $bind(\Illuminate\Log\Context\Repository::class, new \Illuminate\Log\Context\Repository($app->make('events')));
        }
        if (class_exists(CookieJar::class)) {
            $cookies = new CookieJar();
            $bind('cookie', $cookies);
            $bind(QueueingFactory::class, $cookies);
        }
        if (!$app->bound(Freeform::class) && class_exists(Freeform::class)) {
            $app->singleton(Freeform::class, static fn ($container) => new Freeform($container));
        }
        if (!$app->bound('db') && class_exists(DatabaseServiceProvider::class)) {
            if ($app->bound('config') && !$app->make('config')->get('database.default')) {
                $app->make('config')->set('database', ['default' => 'testing', 'connections' => ['testing' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]]);
            }
            (new DatabaseServiceProvider($app))->register();
            $db = new DatabaseManager($app, new ConnectionFactory($app));
            $app->instance('db', $db);
            $app->singleton('db.schema', static fn () => $app->make('db')->connection()->getSchemaBuilder());
            Model::setConnectionResolver($db);
        }
    }

    /**
     * Reads a member (`$app->{$name}` / `$app->get{Name}()`) of the fake `Craft::$app`.
     */
    public static function legacy(string $name): mixed
    {
        $craft = \Craft::$app ?? null;
        if (!\is_object($craft)) {
            return null;
        }

        $getter = 'get'.ucfirst($name);
        if (method_exists($craft, $getter) && !($craft instanceof \stdClass)) {
            return $craft->{$getter}();
        }

        return $craft->{$name} ?? null;
    }

    public static function call(?object $target, array $methods, array $arguments, mixed $default): mixed
    {
        if (null === $target) {
            return $default;
        }

        foreach ($methods as $method) {
            if (method_exists($target, $method)) {
                $result = $target->{$method}(...$arguments);
                if (null !== $result) {
                    return $result;
                }
            }
        }

        return $default;
    }
}
