<?php

namespace Solspace\Freeform\Tests\Helpers;

/**
 * Forwards facade-root calls to the matching service of the fake `Craft::$app`.
 *
 * @see LegacyCraftAppBridge
 */
class LegacyServiceProxy
{
    /**
     * @param array<string, string> $methods        native method => legacy method
     * @param string[]              $collections    native methods that return a Collection (legacy ones return arrays)
     * @param null|int              $limitArguments forward only this many leading arguments
     * @param null|object           $fallback       used when the fake `Craft::$app` has no such service
     */
    public function __construct(
        private string $service,
        private array $methods = [],
        private array $collections = [],
        private ?int $limitArguments = null,
        private ?object $fallback = null,
    ) {}

    public function __call(string $method, array $arguments): mixed
    {
        $service = LegacyCraftAppBridge::legacy($this->service) ?? $this->fallback;
        if (!\is_object($service)) {
            throw new \BadMethodCallException(\sprintf('Craft::$app->%s is not available in this test (called %s()).', $this->service, $method));
        }

        $legacyMethod = $this->methods[$method] ?? $method;
        if (null !== $this->limitArguments) {
            $arguments = \array_slice($arguments, 0, $this->limitArguments);
        }

        $arguments = array_map(
            static fn (mixed $argument) => $argument instanceof \BackedEnum ? $argument->value : $argument,
            $arguments,
        );

        if (!method_exists($service, $legacyMethod) && !method_exists($service, '__call')) {
            // Legacy app-level helpers (e.g. `Craft::$app->getIsMultiSite()`).
            $app = \Craft::$app ?? null;
            $appMethod = 'get'.ucfirst($method) === $legacyMethod ? $legacyMethod : 'getIs'.ucfirst(preg_replace('/^is/', '', $method));
            if (\is_object($app) && method_exists($app, $appMethod)) {
                return $app->{$appMethod}(...$arguments);
            }
        }

        $result = $service->{$legacyMethod}(...$arguments);

        return \is_array($result) && \in_array($method, $this->collections, true) ? collect($result) : $result;
    }

    public function __get(string $name): mixed
    {
        $service = LegacyCraftAppBridge::legacy($this->service) ?? $this->fallback;
        if (!\is_object($service)) {
            return null;
        }

        return $service->{$name};
    }

    public function __isset(string $name): bool
    {
        $service = LegacyCraftAppBridge::legacy($this->service) ?? $this->fallback;

        return \is_object($service) && isset($service->{$name});
    }
}
