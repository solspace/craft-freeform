<?php

namespace Solspace\Freeform\Events\Bags;

/**
 * Dispatched when a value is read from a bag. Listeners may replace the value with `setValue()`.
 *
 * Replaces the legacy `BagInterface::EVENT_ON_GET` Yii event.
 */
class BagGetEvent extends BagModificationEvent {}
