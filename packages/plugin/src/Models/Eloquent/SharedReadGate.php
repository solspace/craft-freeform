<?php

/**
 * Freeform for Craft CMS.
 *
 * @author        Solspace, Inc.
 * @copyright     Copyright (c) 2008-2026, Solspace, Inc.
 *
 * @see           https://docs.solspace.com/craft/freeform
 *
 * @license       https://docs.solspace.com/license-agreement
 */

namespace Solspace\Freeform\Models\Eloquent;

/**
 * Process-wide {@see EloquentReadGate} for a repository.
 *
 * Services that already have per-instance state keep their own private gate (see `StatusesService`); call sites
 * without a natural owner (CP controllers, bundles, `Library` helpers) read through `Repository::gate()`. Every
 * using class gets its own static gate (PHP gives each trait user separate static properties).
 *
 * The using repository must declare `isAvailable(): bool` (static) and be constructible without arguments.
 * Tests swap the repository with `Repository::gate()->set($mock)` and restore it with `->set(null)`.
 */
trait SharedReadGate
{
    private static ?EloquentReadGate $sharedGate = null;

    /**
     * @return EloquentReadGate<static>
     */
    public static function gate(): EloquentReadGate
    {
        return self::$sharedGate ??= new EloquentReadGate(
            static fn (): bool => static::isAvailable(),
            static fn (): static => new static(),
        );
    }
}
