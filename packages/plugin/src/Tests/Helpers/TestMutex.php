<?php

namespace Solspace\Freeform\Tests\Helpers;

/** Lock callbacks used by the cache test bridge. */
interface TestMutex
{
    public function acquire(string $name, int $timeout = 0): bool;

    public function release(string $name): bool;
}
