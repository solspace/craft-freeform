<?php

namespace Solspace\Freeform\Tests\Helpers;

use Illuminate\Cache\ArrayStore;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockTimeoutException;

/**
 * Cache facade root backed by the fake `Craft::$app->cache` when a test provides one,
 * otherwise by a plain in-memory array. Locks use an in-memory {@see ArrayStore}.
 *
 * @see LegacyCraftAppBridge
 */
class LegacyCacheProxy
{
    /** @var array<string, mixed> */
    private array $memory = [];

    private ArrayStore $locks;

    public function __construct()
    {
        $this->locks = new ArrayStore();
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $cache = LegacyCraftAppBridge::legacy('cache');
        if (\is_object($cache)) {
            $value = $cache->get($key);

            return false === $value ? $default : $value;
        }

        return \array_key_exists($key, $this->memory) ? $this->memory[$key] : $default;
    }

    public function put(string $key, mixed $value, mixed $ttl = null): bool
    {
        $cache = LegacyCraftAppBridge::legacy('cache');
        if (\is_object($cache)) {
            return (bool) $cache->set($key, $value, \is_int($ttl) ? $ttl : 0);
        }

        $this->memory[$key] = $value;

        return true;
    }

    public function forget(string $key): bool
    {
        $cache = LegacyCraftAppBridge::legacy('cache');
        if (\is_object($cache)) {
            return (bool) $cache->delete($key);
        }

        unset($this->memory[$key]);

        return true;
    }

    public function has(string $key): bool
    {
        $cache = LegacyCraftAppBridge::legacy('cache');
        if (\is_object($cache)) {
            return (bool) $cache->exists($key);
        }

        return \array_key_exists($key, $this->memory);
    }

    public function flush(): bool
    {
        $cache = LegacyCraftAppBridge::legacy('cache');
        if (\is_object($cache)) {
            return (bool) $cache->flush();
        }

        $this->memory = [];

        return true;
    }

    public function remember(string $key, mixed $ttl, \Closure $callback): mixed
    {
        $value = $this->get($key);
        if (null !== $value) {
            return $value;
        }

        $value = $callback();
        $this->put($key, $value, $ttl);

        return $value;
    }

    public function lock(string $name, int $seconds = 0, ?string $owner = null): Lock
    {
        $mutex = LegacyCraftAppBridge::legacy('mutex');
        if (\is_object($mutex)) {
            return new class($name, $seconds, $owner, $mutex) extends \Illuminate\Cache\Lock {
                public function __construct(string $name, int $seconds, ?string $owner, private object $mutex)
                {
                    parent::__construct($name, $seconds, $owner);
                }

                public function acquire(): bool
                {
                    return (bool) $this->mutex->acquire($this->name, (int) $this->seconds);
                }

                public function block($seconds, $callback = null): mixed
                {
                    if (!$this->mutex->acquire($this->name, (int) $seconds)) {
                        throw new LockTimeoutException();
                    }

                    if ($callback) {
                        try {
                            return $callback();
                        } finally {
                            $this->release();
                        }
                    }

                    return true;
                }

                public function release(): bool
                {
                    return (bool) $this->mutex->release($this->name);
                }

                public function forceRelease(): void
                {
                    $this->mutex->release($this->name);
                }

                protected function getLockTimeoutException(): LockTimeoutException
                {
                    return new LockTimeoutException();
                }

                protected function getCurrentOwner(): string
                {
                    return (string) $this->owner;
                }
            };
        }

        return $this->locks->lock($name, $seconds, $owner);
    }

    public function restoreLock(string $name, string $owner): Lock
    {
        return $this->locks->restoreLock($name, $owner);
    }
}
