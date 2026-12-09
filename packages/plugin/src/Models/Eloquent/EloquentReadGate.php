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

use Illuminate\Support\Facades\Log;

/**
 * Compatibility shared by the Eloquent read repositories.
 *
 * Holds one lazily created repository per service instance and runs reads against it. When the repository is
 * unavailable (Craft 5 / flag off) {@see attempt()} reports "not resolved" and the caller runs the legacy
 * Yii/ActiveRecord query. If Eloquent throws, the failure is logged once and the gate stays closed for the rest
 * of the request, so the legacy path takes over transparently.
 *
 * @template T of object
 */
final class EloquentReadGate
{
    /** @var null|T */
    private ?object $repository = null;
    private bool $failed = false;

    /**
     * @param \Closure(): bool $isAvailable returns whether the Eloquent path may run (Craft 6 + flag)
     * @param \Closure(): T    $factory     creates the repository
     */
    public function __construct(
        private readonly \Closure $isAvailable,
        private readonly \Closure $factory,
    ) {}

    /**
     * Test seam / manual override. Pass null to re-evaluate availability.
     *
     * @param null|T $repository
     */
    public function set(?object $repository): void
    {
        $this->repository = $repository;
        $this->failed = false;
    }

    /**
     * @return null|T
     */
    public function repository(): ?object
    {
        if (null === $this->repository) {
            if ($this->failed || !($this->isAvailable)()) {
                return null;
            }

            $this->repository = ($this->factory)();
        }

        return $this->repository;
    }

    /**
     * Runs `$read` against the repository.
     *
     * @param \Closure(T): mixed $read
     *
     * @return array{0: bool, 1: mixed} `[true, result]` when Eloquent answered, `[false, null]` when the caller
     *                                  must use the legacy query
     */
    public function attempt(\Closure $read, string $context): array
    {
        $repository = $this->repository();
        if (!$repository) {
            return [false, null];
        }

        try {
            return [true, $read($repository)];
        } catch (\Throwable $exception) {
            $this->repository = null;
            $this->failed = true;

            Log::error('Freeform Eloquent read failed, falling back to ActiveRecord: '.$exception->getMessage(), ['category' => $context]);

            return [false, null];
        }
    }
}
