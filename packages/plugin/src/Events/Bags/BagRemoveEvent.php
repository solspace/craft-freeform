<?php

namespace Solspace\Freeform\Events\Bags;

/**
 * Dispatched when a value is about to be removed from a bag.
 *
 * Replaces the legacy `BagInterface::EVENT_ON_REMOVE` Yii event.
 */
class BagRemoveEvent extends BagModificationEvent {}
