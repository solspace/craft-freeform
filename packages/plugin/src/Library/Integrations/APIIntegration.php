<?php

namespace Solspace\Freeform\Library\Integrations;

use JetBrains\PhpStorm\ArrayShape;
use Psr\Http\Message\ResponseInterface;
use Solspace\Freeform\Attributes\Property\Implementations\FieldMapping\FieldMapItem;
use Solspace\Freeform\Attributes\Property\Implementations\FieldMapping\FieldMapping;
use Solspace\Freeform\Events\Integrations\AfterProcessMappingEvent;
use Solspace\Freeform\Events\Integrations\BeforeProcessMappingEvent;
use Solspace\Freeform\Events\Integrations\BuildMappingContextEvent;
use Solspace\Freeform\Events\Integrations\CrmIntegrations\ProcessValueEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Activity\ActivityContext;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

abstract class APIIntegration extends BaseIntegration implements APIIntegrationInterface
{
    /**
     * Returns a combined URL of api root + endpoint.
     */
    protected function getEndpoint(string $endpoint): string
    {
        $root = rtrim($this->getApiRootUrl(), '/');
        $endpoint = ltrim($endpoint, '/');

        return "{$root}/{$endpoint}";
    }

    abstract protected function getProcessableFields(string $category): array;

    #[ArrayShape([
        0 => ResponseInterface::class,
        1 => 'object|array',
    ])]
    protected function getJsonResponse(ResponseInterface $response): array
    {
        return [$response, json_decode($response->getBody()->getContents())];
    }

    protected function processMapping(Form $form, ?FieldMapping $mapping, string $category): array
    {
        if (null === $mapping) {
            $this->logger->debug('Mapping empty - skipping.', ['category' => $category, 'activityReason' => ActivityContext::INTEGRATION_NO_MAPPING]);

            return [];
        }

        $dispatcher = app(FreeformDispatcher::class);

        $event = $dispatcher->dispatch(new BuildMappingContextEvent($form, $this, ['category' => $category]));
        $mappingContext = $event->getContext();

        $event = $dispatcher->dispatch(new BeforeProcessMappingEvent(
            $this,
            $form,
            $this->getProcessableFields($category),
        ));

        $fields = $event->getFields();
        $keyValueMap = $event->getMappedValues();
        foreach ($mapping as $item) {
            $integrationField = $fields[$item->getSource()] ?? null;
            if (!$integrationField) {
                continue;
            }

            if (FieldMapItem::TYPE_RELATION === $item->getType() && empty($item->getValue())) {
                continue;
            }

            $freeformField = FieldMapItem::TYPE_RELATION === $item->getType() ? $item->getField($form) : null;

            $key = $item->getSource();
            $value = $item->extractValue($form, $mappingContext);

            $event = $dispatcher->dispatch(new ProcessValueEvent(
                $this,
                $form,
                $integrationField,
                $freeformField,
                $value
            ));

            $keyValueMap[$key] = $event->getValue();
        }

        $event = $dispatcher->dispatch(new AfterProcessMappingEvent($this, $form, $fields, $keyValueMap));

        $mappedValues = $event->getMappedValues();
        if (empty($mappedValues)) {
            $this->logger->debug('Mapping empty - skipping.', ['category' => $category, 'activityReason' => ActivityContext::INTEGRATION_NO_MAPPING]);

            return [];
        }

        $this->logger->debug('Mapping processed', ['category' => $category, 'mapping' => $keyValueMap]);

        return $mappedValues;
    }
}
