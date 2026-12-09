<?php

namespace Solspace\Freeform\Events\Integrations;

use CraftCms\Cms\Support\Arr;
use GuzzleHttp\HandlerStack;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Integrations\IntegrationInterface;
use Solspace\Freeform\Models\IntegrationModel;

/**
 * Freeform-owned event (no Yii base). Dispatched via {@see FreeformDispatcher}.
 */
class GetAuthorizedClientEvent
{
    private array $config = [];
    private ?HandlerStack $stack = null;

    public function __construct(
        private IntegrationInterface $integration,
        public readonly ?IntegrationModel $backgroundCheck = null,
    ) {}

    public function getIntegration(): IntegrationInterface
    {
        return $this->integration;
    }

    public function getConfig(): array
    {
        return $this->config;
    }

    public function setConfig(array $config): self
    {
        $this->config = $config;

        return $this;
    }

    public function addConfig(array $config): self
    {
        $this->config = Arr::merge($this->config, $config);

        return $this;
    }

    public function getStack(): ?HandlerStack
    {
        return $this->stack;
    }

    public function pushToStack(callable $middleware, string $name = ''): self
    {
        if (null === $this->stack) {
            $this->stack = HandlerStack::create();
        }

        $this->stack->push($middleware, $name);

        return $this;
    }
}
