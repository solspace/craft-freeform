<?php

namespace Solspace\Freeform\Events\Integrations;

use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Integrations\IntegrationInterface;
use Solspace\Freeform\Models\IntegrationModel;

/**
 * Freeform-owned cancelable event (no Yii / Craft base). Dispatched via {@see FreeformDispatcher}.
 *
 * Listen for the phase subclasses {@see BeforeSaveEvent} and {@see AfterSaveEvent}.
 */
class SaveEvent extends CancelableEvent
{
    public function __construct(
        private IntegrationModel $model,
        private IntegrationInterface $integration,
        private bool $new,
    ) {}

    public function fields(): array
    {
        return ['isValid', 'model', 'integration', 'new'];
    }

    public function getModel(): IntegrationModel
    {
        return $this->model;
    }

    public function getIntegration(): IntegrationInterface
    {
        return $this->integration;
    }

    public function isNew(): bool
    {
        return $this->new;
    }
}
