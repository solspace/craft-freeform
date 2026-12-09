<?php

namespace Solspace\Freeform\Library\Compatibility;

use CraftCms\Cms\Component\Exceptions\UnknownPropertyException;
use CraftCms\Cms\Plugin\Concerns\HasViews;
use CraftCms\Cms\View\TemplateRoots;
use Solspace\Freeform\Services\DiagnosticsService;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\SettingsService;
use Solspace\Freeform\Services\SubmissionsService;

/**
 * Craft 6 plugin service access.
 *
 * Resolves Freeform services from the Laravel container via {@see FreeformServiceMap}.
 * Yii Module registration is a no-op — CP/API/controllers are Laravel routes.
 */
trait YiiComponentPluginTrait
{
    /** @var array<string, array|class-string|object> */
    private array $freeformComponents = [];

    public function __get($name)
    {
        if ('id' === $name) {
            return $this->handle ?? 'freeform';
        }

        if (isset($this->freeformComponents[$name]) || null !== FreeformServiceMap::classFor($name)) {
            return $this->resolveFreeformComponent($name);
        }

        if (property_exists($this, $name)) {
            return $this->{$name};
        }

        throw new UnknownPropertyException('Getting unknown property: '.static::class."::\${$name}");
    }

    public function __isset($name): bool
    {
        return 'id' === $name
            || isset($this->freeformComponents[$name])
            || null !== FreeformServiceMap::classFor($name)
            || property_exists($this, $name);
    }

    public function setComponents(array $components): void
    {
        foreach ($components as $id => $definition) {
            $this->freeformComponents[$id] = $definition;

            $class = \is_string($definition) ? $definition : FreeformServiceMap::classFor((string) $id);
            if (!\is_string($class) || !class_exists($class)) {
                continue;
            }

            if (!app()->bound($class)) {
                app()->singleton($class);
            }
        }
    }

    /**
     * @template T of object
     *
     * @param ?class-string<T> $expectedClass
     *
     * @return ($expectedClass is null ? object: T)
     */
    public function resolveService(string $id, ?string $expectedClass = null): object
    {
        if (null !== $expectedClass && app()->bound($expectedClass)) {
            $instance = app($expectedClass);
            $this->freeformComponents[$id] ??= $instance;

            return $instance;
        }

        return $this->resolveFreeformComponent($id);
    }

    public function forms(): FormsService
    {
        return $this->resolveService('forms', FormsService::class);
    }

    public function settings(): SettingsService
    {
        return $this->resolveService('settings', SettingsService::class);
    }

    public function diagnostics(): DiagnosticsService
    {
        return $this->resolveService('diagnostics', DiagnosticsService::class);
    }

    public function submissions(): SubmissionsService
    {
        return $this->resolveService('submissions', SubmissionsService::class);
    }

    /**
     * No-op: Yii controllers deleted; HasRoutes / Laravel router owns CP + site URLs.
     * {@see $controllerMap} retained for FeatureBundle call sites that still assign keys.
     */
    protected function registerFreeformYiiApplicationModule(): void {}

    /**
     * No-op: {@see HasViews} already registers the
     * plugin-handle CP template root, and Yii `View::getCpTemplateRoots()` reads
     * {@see TemplateRoots}.
     */
    protected function registerFreeformCpTemplateRoots(): void {}

    private function resolveFreeformComponent(string $name): object
    {
        $definition = $this->freeformComponents[$name] ?? FreeformServiceMap::classFor($name);
        if (\is_object($definition)) {
            return $definition;
        }

        $class = \is_string($definition) ? $definition : FreeformServiceMap::classFor($name);
        if (!\is_string($class) || !class_exists($class)) {
            throw new UnknownPropertyException('Getting unknown property: '.static::class."::\${$name}");
        }

        if (!app()->bound($class)) {
            app()->singleton($class);
        }

        $instance = app($class);
        $this->freeformComponents[$name] = $instance;

        return $instance;
    }
}
