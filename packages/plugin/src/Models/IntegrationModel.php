<?php

/**
 * Freeform for Craft CMS.
 *
 * @author        Solspace, Inc.
 * @copyright     Copyright (c) 2008-2026, Solspace, Inc.
 *
 * @see           https://docs.solspace.com/craft/freeform
 *
 * @license       https://docs.solspace.com/license-agreement
 */

namespace Solspace\Freeform\Models;

use CraftCms\Cms\Support\Url;
use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Attributes\Property\Input\TabularData;
use Solspace\Freeform\Attributes\Property\Property;
use Solspace\Freeform\Bundles\Attributes\Property\PropertyProvider;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationLoggerProvider;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationTypeProvider;
use Solspace\Freeform\Integrations\Single\PostForwarding\PostForwarding;
use Solspace\Freeform\Integrations\Webhooks\Slack\Slack;
use Solspace\Freeform\Library\Exceptions\Integrations\IntegrationNotFoundException;
use Solspace\Freeform\Library\Helpers\SecurityHelper;
use Solspace\Freeform\Library\Helpers\StringHelper;
use Solspace\Freeform\Library\Integrations\IntegrationInterface;
use Solspace\Freeform\Library\Models\SoftModelBag;

/** Plain DTO + SoftModelBag. */
class IntegrationModel
{
    use SoftModelBag {
        setAttributes as private softSetAttributes;
    }

    public ?int $id = null;
    public ?int $instanceId = null;
    public ?string $uid = null;
    public ?string $instanceUid = null;
    public bool $enabled = false;
    public bool $legacy = false;
    public bool $connectionEstablished = false;
    public bool $allowAdvancedSlackTwig = false;
    public bool $allowAdvancedForwardingDestinations = false;
    public ?string $name = null;
    public ?string $handle = null;
    public ?string $type = null;
    public ?string $class = null;
    public array $metadata = [];

    public static function create(string $type): self
    {
        $model = new self();
        $model->type = $type;
        $model->enabled = true;
        $model->legacy = false;

        return $model;
    }

    public function setAttributes($values, $safeOnly = true): void
    {
        if (\is_array($values) && \array_key_exists('metadata', $values)) {
            $metadata = $values['metadata'];
            if (\is_string($metadata)) {
                $decoded = json_decode($metadata, true);
                $values['metadata'] = \is_array($decoded) ? $decoded : [];
            } elseif (null === $metadata) {
                $values['metadata'] = [];
            }
        }

        $this->softSetAttributes($values, $safeOnly);
    }

    public function safeAttributes(): array
    {
        return [
            'enabled',
            'legacy',
            'connectionEstablished',
            'name',
            'handle',
            'class',
            'metadata',
        ];
    }

    public function getCpEditUrl(): string
    {
        $id = $this->id;
        $type = $this->type;

        return Url::cpUrl("freeform/settings/{$type}/{$id}");
    }

    public function getTypeDefinition(): Type
    {
        $object = $this->getIntegrationObject();
        $type = $object->getTypeDefinition();

        $propertyProvider = app(PropertyProvider::class);

        $type->properties = $propertyProvider->getEditableProperties($object, $object);

        return $type;
    }

    public function getIntegrationObject(): IntegrationInterface
    {
        $className = $this->class;

        if (!class_exists($className)) {
            throw new IntegrationNotFoundException(\sprintf('"%s" class does not exist', $className));
        }

        $typeProvider = app(IntegrationTypeProvider::class);
        $loggerProvider = app(IntegrationLoggerProvider::class);

        $type = $typeProvider->getTypeDefinition($className);
        $logger = $loggerProvider->getLogger($type);

        $object = new $className(
            $this->id,
            $this->instanceId,
            $this->uid,
            $this->instanceUid,
            $this->enabled,
            $this->legacy,
            $this->handle ?? '',
            $this->name ?? '',
            $type,
            $logger,
        );

        $propertyProvider = app(PropertyProvider::class);
        $properties = $propertyProvider->getEditableProperties($object);
        foreach ($properties as $property) {
            if ($property->hasFlag(IntegrationInterface::FLAG_READONLY) && $property->valueGenerator) {
                $value = $property->valueGenerator->generateValue(null, $this);
                $propertyProvider->setObjectValue($object, $property->handle, $value);
            }
        }

        $metadata = $this->metadata;
        if ($object instanceof Slack) {
            unset($metadata[Slack::ADVANCED_TWIG]);
            $object->setAdvancedTwigEnabled($this->allowAdvancedSlackTwig);
        }
        if ($object instanceof PostForwarding) {
            unset($metadata[PostForwarding::ADVANCED_DESTINATIONS]);
            $object->setAdvancedDestinationsAllowed($this->allowAdvancedForwardingDestinations);
        }
        $propertyProvider->setObjectProperties($object, $metadata, [$this, 'propertyUpdateCallback']);

        return $object;
    }

    public function propertyUpdateCallback(mixed $value, ?Property $property): mixed
    {
        if (null === $property) {
            return $value;
        }

        if ($property->hasFlag(IntegrationInterface::FLAG_ENCRYPTED)) {
            if (null === $value || StringHelper::isEnvVariable($value)) {
                return $value;
            }

            $decoded = SecurityHelper::decrypt($value);
            if ($property instanceof TabularData) {
                return false === $decoded ? [] : (json_decode($decoded, true) ?? []);
            }

            return $decoded;
        }

        if ($property->hasFlag(IntegrationInterface::FLAG_READONLY)) {
            return null;
        }

        return $value;
    }
}
