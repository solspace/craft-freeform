<?php

namespace Solspace\Freeform\Library\Events;

use Illuminate\Contracts\Events\Dispatcher;

/**
 * Native Freeform event bus.
 *
 * Prefer this over Yii Event::on() / Event::trigger()
 * for Freeform-owned events. Craft / Laravel listeners receive the event object.
 */
final class FreeformDispatcher
{
    public function __construct(
        private readonly Dispatcher $events,
    ) {}

    /**
     * @param class-string $event
     */
    public function listen(string $event, array|callable|string $listener): void
    {
        $this->events->listen($event, $listener);
    }

    /**
     * @param class-string $event
     */
    public function hasListeners(string $event): bool
    {
        return $this->events->hasListeners($event);
    }

    /**
     * Register a one-shot listener (fires at most once for this registration).
     *
     * @param class-string $event
     */
    public function once(string $event, array|callable|string $listener): void
    {
        $fired = false;
        $this->events->listen($event, static function (...$payload) use (&$fired, $listener) {
            if ($fired) {
                return null;
            }

            $fired = true;

            return $listener(...$payload);
        });
    }

    /**
     * @template T of object
     *
     * @param T $event
     *
     * @return T
     */
    public function dispatch(object $event): object
    {
        $result = $this->events->dispatch($event);

        return \is_object($result) ? $result : $event;
    }
}
