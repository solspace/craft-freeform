<?php

namespace Solspace\Freeform\Events;

/**
 * Native cancelable event base (no Yii / Craft CancelableEvent).
 * Keep public {@see $isValid} for existing listeners that set `$event->isValid = false`.
 */
class CancelableEvent
{
    public bool $isValid = true;
}
