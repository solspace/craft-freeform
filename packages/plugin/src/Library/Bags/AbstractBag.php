<?php

namespace Solspace\Freeform\Library\Bags;

use Illuminate\Container\Container;
use Solspace\Freeform\Events\Bags\BagGetEvent;
use Solspace\Freeform\Events\Bags\BagModificationEvent;
use Solspace\Freeform\Events\Bags\BagRemoveEvent;
use Solspace\Freeform\Events\Bags\BagSetEvent;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Exceptions\FreeformException;

abstract class AbstractBag implements BagInterface
{
    /** @var array */
    protected $contents;

    public function __construct(array $contents = [])
    {
        $this->contents = $contents;
    }

    public function __get($name)
    {
        return $this->get($name);
    }

    public function __set($name, $value)
    {
        return $this->set($name, $value);
    }

    public function __isset($name)
    {
        return true;
    }

    public function isset(string $key): bool
    {
        return isset($this->contents[$key]);
    }

    public function get(string $key, $defaultValue = null)
    {
        $value = $this->contents[$key] ?? $defaultValue;
        $event = $this->dispatchModification(BagGetEvent::class, $key, $value);

        return $event ? $event->getValue() : $value;
    }

    public function set(string $key, $value): BagInterface
    {
        $this->contents[$key] = $value;
        $this->dispatchModification(BagSetEvent::class, $key, $value);

        return $this;
    }

    public function remove(string $key): BagInterface
    {
        $this->dispatchModification(BagRemoveEvent::class, $key, $this->contents[$key] ?? null);
        unset($this->contents[$key]);

        return $this;
    }

    public function merge($bag): BagInterface
    {
        if (!\is_array($bag) && !$bag instanceof BagInterface) {
            throw new FreeformException('Cannot merge incompatible bags');
        }

        foreach ($bag as $key => $value) {
            $this->set($key, $value);
        }

        return $this;
    }

    public function toArray(): array
    {
        return $this->contents;
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->contents);
    }

    /**
     * Bags are used well before (and outside of) a booted application, so the event is only
     * constructed and dispatched when a Freeform dispatcher is bound and has listeners for the phase.
     *
     * @param class-string<BagModificationEvent> $eventClass
     */
    private function dispatchModification(string $eventClass, string $key, mixed $value): ?BagModificationEvent
    {
        if (!class_exists(Container::class)) {
            return null;
        }

        $container = Container::getInstance();
        if (!$container->bound(FreeformDispatcher::class)) {
            return null;
        }

        $dispatcher = $container->make(FreeformDispatcher::class);
        if (!$dispatcher->hasListeners($eventClass)) {
            return null;
        }

        return $dispatcher->dispatch(new $eventClass($this, $key, $value));
    }
}
