<?php

namespace Solspace\Freeform\Services;

use Illuminate\Support\Facades\Cache;

class LockService
{
    public function isLocked(string $key, int $seconds): bool
    {
        if (!Cache::has($key)) {
            Cache::put($key, $key, $seconds);

            return false;
        }

        return true;
    }

    public function isLockedWithGuard(string $cacheKey, string $lockKey, int $interval): bool
    {
        $now = time();

        $lastRun = (int) Cache::get($cacheKey, 0);

        // Bail out if it's already locked / too soon
        if ($lastRun && ($now - $lastRun) < $interval) {
            return true;
        }

        // Try to acquire mutex to double-check under safe conditions
        $lock = Cache::lock($lockKey, 1);
        if ($lock->get()) {
            try {
                $lastRun = (int) Cache::get($cacheKey, 0);
                if ($lastRun && ($now - $lastRun) < $interval) {
                    return true;
                }

                // Set the cache now so other processes back off
                Cache::put($cacheKey, $now, $interval);

                return false;
            } finally {
                $lock->release();
            }
        }

        // If mutex is not available, assume it's locked
        return true;
    }
}
