<?php

namespace Solspace\Freeform\Tests\Helpers;

use Illuminate\Contracts\Events\Dispatcher;

/**
 * Minimal in-memory dispatcher for Freeform unit tests (no illuminate/events package).
 */
final class ArrayEventDispatcher implements Dispatcher
{
    /** @var array<string, list<array|callable|string>> */
    private array $listeners = [];

    public function listen($events, $listener = null): void
    {
        foreach ((array) $events as $event) {
            $this->listeners[$event][] = $listener;
        }
    }

    public function hasListeners($eventName): bool
    {
        return !empty($this->listeners[$eventName]);
    }

    public function subscribe($subscriber): void
    {
        throw new \BadMethodCallException('Not used in Freeform unit tests.');
    }

    public function until($event, $payload = []): mixed
    {
        return $this->dispatch($event, $payload, true);
    }

    public function dispatch($event, $payload = [], $halt = false): mixed
    {
        $name = \is_object($event) ? $event::class : (string) $event;
        $payload = \is_object($event) ? [$event] : (array) $payload;

        foreach ($this->listeners[$name] ?? [] as $listener) {
            $response = $listener(...$payload);
            if ($halt && null !== $response) {
                return $response;
            }
        }

        return \is_object($event) ? $event : null;
    }

    public function push($event, $payload = []): void {}

    public function flush($event): void {}

    public function forget($event): void
    {
        unset($this->listeners[$event]);
    }

    public function forgetPushed(): void {}
}
