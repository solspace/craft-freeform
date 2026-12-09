<?php

namespace Solspace\Freeform\Events\Integrations;

use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Integrations\IntegrationInterface;
use Solspace\Freeform\Models\IntegrationModel;

/**
 * Freeform-owned event (no Yii base). Dispatched via {@see FreeformDispatcher}.
 */
class FailedRequestEvent extends CancelableEvent
{
    private bool $retry = false;

    public function __construct(
        private ?Form $form,
        private IntegrationInterface $integration,
        private \Exception $exception,
        public readonly bool $isConnectionCheck = false,
        public readonly ?IntegrationModel $backgroundCheck = null,
    ) {}

    public function getForm(): ?Form
    {
        return $this->form;
    }

    public function getIntegration(): IntegrationInterface
    {
        return $this->integration;
    }

    public function getException(): \Exception
    {
        return $this->exception;
    }

    public function isRetry(): bool
    {
        return $this->retry;
    }

    public function triggerRetry(): void
    {
        $this->retry = true;
    }
}
