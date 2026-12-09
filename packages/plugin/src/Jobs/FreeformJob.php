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

namespace Solspace\Freeform\Jobs;

use craft\queue\JobInterface as LegacyJobInterface;
use CraftCms\Cms\Queue\Job as SoftJob;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Freeform queue job.
 *
 * Extends {@see SoftJob} (Laravel {@see ShouldQueue}) so jobs
 * dispatch via {@see dispatch()} / {@see FreeformQueueHandler::push}. workers and
 * FreeformQueueHandler sync both call {@see handle()}.
 *
 * Concrete jobs keep {@see execute()} as the work method; {@see handle()} delegates to it.
 * The adapter's interface lets jobs serialized before the native port finish through their existing wrapper.
 */
abstract class FreeformJob extends SoftJob implements LegacyJobInterface
{
    public ?string $description = null;

    /**
     * @param array<string, mixed> $config Yii-style property bag (e.g. `['generationId' => $id]`)
     */
    public function __construct(array $config = [])
    {
        parent::__construct();

        foreach ($config as $name => $value) {
            if ('timeout' === $name || property_exists($this, $name)) {
                $this->{$name} = $value;
            }
        }
    }

    public function handle(): void
    {
        $this->execute(null);
    }

    /**
     * @param mixed $queue Unused under; kept so concrete jobs stay drop-in
     */
    abstract public function execute($queue): void;
}
