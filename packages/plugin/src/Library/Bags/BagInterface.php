<?php

namespace Solspace\Freeform\Library\Bags;

use Solspace\Freeform\Events\Bags\BagGetEvent;
use Solspace\Freeform\Events\Bags\BagRemoveEvent;
use Solspace\Freeform\Events\Bags\BagSetEvent;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

interface BagInterface extends \JsonSerializable, \IteratorAggregate
{
    /**
     * @deprecated 6.0.0 Listen for {@see BagSetEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_ON_SET = 'set';

    /**
     * @deprecated 6.0.0 Listen for {@see BagGetEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_ON_GET = 'get';

    /**
     * @deprecated 6.0.0 Listen for {@see BagRemoveEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_ON_REMOVE = 'remove';

    public function isset(string $key): bool;

    public function get(string $key, $defaultValue = null);

    public function set(string $key, $value): self;

    public function remove(string $key): self;

    /**
     * @param array|BagInterface $bag
     */
    public function merge($bag): self;
}
