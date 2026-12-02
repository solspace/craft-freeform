<?php

namespace Solspace\Freeform\Events\Integrations;

use Psr\Http\Message\ResponseInterface;
use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Integrations\IntegrationInterface;

/**
 * Freeform-owned event (no Yii base). Dispatched via {@see FreeformDispatcher}.
 */
class IntegrationResponseEvent extends CancelableEvent
{
    public function __construct(
        private IntegrationInterface $integration,
        private string $category,
        private ResponseInterface $response
    ) {}

    public function fields(): array
    {
        return [
            'isValid',
            'integration',
            'category',
            'response',
        ];
    }

    public function getIntegration(): IntegrationInterface
    {
        return $this->integration;
    }

    public function getCategory(): string
    {
        return $this->category;
    }

    public function getResponse(): ResponseInterface
    {
        return $this->response;
    }

    public function getResponseBodyAsString(): string
    {
        return (string) $this->getResponse()->getBody();
    }
}
