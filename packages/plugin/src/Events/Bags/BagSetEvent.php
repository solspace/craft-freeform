<?php

namespace Solspace\Freeform\Events\Bags;

/**
 * Dispatched when a value is written to a bag.
 *
 * Replaces the legacy `BagInterface::EVENT_ON_SET` Yii event.
 */
class BagSetEvent extends BagModificationEvent {}
