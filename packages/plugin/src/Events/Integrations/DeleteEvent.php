<?php

namespace Solspace\Freeform\Events\Integrations;

use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Models\IntegrationModel;

/**
 * Freeform-owned cancelable event (no Yii / Craft base). Dispatched via {@see FreeformDispatcher}.
 *
 * Listen for the phase subclasses {@see BeforeDeleteEvent} and {@see AfterDeleteEvent}.
 */
class DeleteEvent extends CancelableEvent
{
    public function __construct(private IntegrationModel $model) {}

    public function fields(): array
    {
        return ['isValid', 'model'];
    }

    public function getModel(): IntegrationModel
    {
        return $this->model;
    }
}
