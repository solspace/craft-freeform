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

namespace Solspace\Freeform\Integrations\CRM\HubSpot\Versions;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Attributes\Property\Delimiter;
use Solspace\Freeform\Attributes\Property\Edition;
use Solspace\Freeform\Attributes\Property\Flag;
use Solspace\Freeform\Attributes\Property\Implementations\FieldMapping\FieldMapping;
use Solspace\Freeform\Attributes\Property\Input;
use Solspace\Freeform\Attributes\Property\Input\Special\Properties\FieldMappingTransformer;
use Solspace\Freeform\Attributes\Property\ValueTransformer;
use Solspace\Freeform\Attributes\Property\VisibilityFilter;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Activity\ActivityContext;
use Solspace\Freeform\Library\Exceptions\Integrations\IntegrationException;
use Solspace\Freeform\Library\Integrations\DataObjects\FieldObject;
use Solspace\Freeform\Library\Integrations\Types\CRM\CRMIntegration;

#[Edition(Edition::PRO)]
#[Type(
    name: 'HubSpot (Service Key)',
    type: Type::TYPE_CRM,
    readme: __DIR__.'/../README-service-key.md',
    iconPath: __DIR__.'/../icon.svg',
)]
class HubSpotServiceKey extends CRMIntegration
{
    private const API_VERSION = '2026-09';

    private const CATEGORY_CONTACT = 'Contact';
    private const CATEGORY_COMPANY = 'Company';
    private const CATEGORY_DEAL = 'Deal';

    private const ASSOCIATION_NAMES = ['contacts' => 'contact', 'companies' => 'company', 'deals' => 'deal'];

    #[Flag(self::FLAG_GLOBAL_PROPERTY)]
    #[Flag(self::FLAG_ENV_SUGGEST)]
    #[Flag(self::FLAG_ENCRYPTED)]
    #[VisibilityFilter('Boolean(enabled)')]
    #[Input\Text(
        label: 'Service Key',
        instructions: 'Enter a HubSpot Service Key or a Craft environment variable that contains it.',
        order: 1,
    )]
    protected ?string $serviceKey = null;

    #[Flag(self::FLAG_INSTANCE_ONLY)]
    #[VisibilityFilter('Boolean(enabled)')]
    #[Delimiter('Deals')]
    #[Input\Boolean(
        label: 'Map to Deals',
        instructions: 'Send mapped values to HubSpot deals.',
        order: 5,
    )]
    protected bool $mapDeals = false;

    #[Flag(self::FLAG_INSTANCE_ONLY)]
    #[ValueTransformer(FieldMappingTransformer::class)]
    #[VisibilityFilter('Boolean(enabled)')]
    #[VisibilityFilter('Boolean(values.mapDeals)')]
    #[Input\Special\Properties\FieldMapping(
        instructions: 'Select the Freeform fields to be mapped to the applicable HubSpot Deal fields',
        order: 6,
        source: 'api/integrations/crm/fields/'.self::CATEGORY_DEAL,
        parameterFields: ['id' => 'id'],
    )]
    protected ?FieldMapping $dealMapping = null;

    #[Flag(self::FLAG_INSTANCE_ONLY)]
    #[VisibilityFilter('Boolean(enabled)')]
    #[VisibilityFilter('Boolean(values.mapDeals)')]
    #[Input\Text(
        label: 'Existing Deal Record ID',
        instructions: 'Enter the HubSpot Record ID to update the same deal on each submission, or leave blank to create a deal on each submission.',
        order: 7,
    )]
    protected ?string $dealRecordId = null;

    #[Flag(self::FLAG_INSTANCE_ONLY)]
    #[VisibilityFilter('Boolean(enabled)')]
    #[Delimiter('Contacts')]
    #[Input\Boolean(
        label: 'Map to Contacts',
        instructions: 'Send mapped values to HubSpot contacts.',
        order: 8,
    )]
    protected bool $mapContacts = false;

    #[Flag(self::FLAG_INSTANCE_ONLY)]
    #[ValueTransformer(FieldMappingTransformer::class)]
    #[VisibilityFilter('Boolean(enabled)')]
    #[VisibilityFilter('Boolean(values.mapContacts)')]
    #[Input\Special\Properties\FieldMapping(
        instructions: 'Select the Freeform fields to be mapped to the applicable HubSpot Contacts fields',
        order: 9,
        source: 'api/integrations/crm/fields/'.self::CATEGORY_CONTACT,
        parameterFields: ['id' => 'id'],
    )]
    protected ?FieldMapping $contactMapping = null;

    #[Flag(self::FLAG_INSTANCE_ONLY)]
    #[VisibilityFilter('Boolean(enabled)')]
    #[Delimiter('Companies')]
    #[Input\Boolean(
        label: 'Map to Companies',
        instructions: 'Send mapped values to HubSpot companies.',
        order: 10,
    )]
    protected bool $mapCompanies = false;

    #[Flag(self::FLAG_INSTANCE_ONLY)]
    #[ValueTransformer(FieldMappingTransformer::class)]
    #[VisibilityFilter('Boolean(enabled)')]
    #[VisibilityFilter('Boolean(values.mapCompanies)')]
    #[Input\Special\Properties\FieldMapping(
        instructions: 'Select the Freeform fields to be mapped to the applicable HubSpot Company fields',
        order: 11,
        source: 'api/integrations/crm/fields/'.self::CATEGORY_COMPANY,
        parameterFields: ['id' => 'id'],
    )]
    protected ?FieldMapping $companyMapping = null;

    public function getServiceKey(): ?string
    {
        return $this->getProcessedValue($this->serviceKey);
    }

    public function getApiRootUrl(): string
    {
        return 'https://api.hubapi.com/crm';
    }

    public function checkConnection(Client $client): bool
    {
        [$response, $data] = $this->getJsonResponse(
            $client->get($this->getObjectEndpoint('contacts'), ['query' => ['limit' => 1]])
        );

        return 200 === $response->getStatusCode() && \is_array($data->results ?? null);
    }

    public function fetchFields(string $category, Client $client): array
    {
        $objectType = match ($category) {
            self::CATEGORY_CONTACT => 'contacts',
            self::CATEGORY_COMPANY => 'companies',
            self::CATEGORY_DEAL => 'deals',
            default => throw new IntegrationException('Unknown HubSpot field category.'),
        };

        [, $data] = $this->getJsonResponse(
            $client->get($this->getEndpoint('properties/'.self::API_VERSION.'/'.$objectType))
        );

        if (!\is_array($data->results ?? null)) {
            throw new IntegrationException('Could not fetch HubSpot fields for '.$category);
        }

        $fields = [];
        foreach ($data->results as $property) {
            if (($property->modificationMetadata->readOnlyValue ?? false)
                || ($property->hidden ?? false)
                || ($property->calculated ?? false)
                || ($property->archived ?? false)
            ) {
                continue;
            }

            $type = match ($property->type) {
                // The API takes strings. Freeform's numeric conversion strips decimals.
                'string', 'phone_number', 'number', 'bool' => FieldObject::TYPE_STRING,
                'date' => FieldObject::TYPE_DATE,
                'datetime' => FieldObject::TYPE_MICROTIME,
                'enumeration' => FieldObject::TYPE_ARRAY,
                default => null,
            };

            if (null === $type) {
                continue;
            }

            $options = array_map(
                static fn (\stdClass $option) => ['key' => $option->value, 'label' => $option->label],
                $property->options ?? [],
            );

            $fields[] = new FieldObject($property->name, $property->label, $type, $category, false, $options);
        }

        return $fields;
    }

    public function push(Form $form, Client $client): void
    {
        $records = [
            'contacts' => [self::CATEGORY_CONTACT, $this->mapContacts, $this->contactMapping],
            'companies' => [self::CATEGORY_COMPANY, $this->mapCompanies, $this->companyMapping],
            'deals' => [self::CATEGORY_DEAL, $this->mapDeals, $this->dealMapping],
        ];

        $ids = [];
        foreach ($records as $objectType => [$category, $enabled, $mapping]) {
            if (!$enabled) {
                continue;
            }

            $properties = $this->processMapping($form, $mapping, $category);
            if (!$properties) {
                continue;
            }

            $recordId = match ($objectType) {
                'contacts' => $this->findContactId($client, $properties['email'] ?? ''),
                'companies' => $this->findCompanyId($client, $properties['domain'] ?? ''),
                'deals' => $this->getDealRecordId(),
            };

            $ids[$objectType] = $this->saveRecord($client, $objectType, $category, $properties, $recordId);
        }

        $this->associateRecords($client, $ids);
    }

    private function getDealRecordId(): ?string
    {
        $id = trim($this->dealRecordId ?? '');
        if ('' === $id) {
            return null;
        }

        if (!ctype_digit($id) || str_starts_with($id, '0')) {
            throw new IntegrationException('The existing HubSpot Deal Record ID must be a positive numeric ID.');
        }

        return $id;
    }

    private function findContactId(Client $client, string $email): ?string
    {
        if ('' === $email) {
            return null;
        }

        try {
            [, $data] = $this->getJsonResponse(
                $client->get($this->getObjectEndpoint('contacts/'.rawurlencode($email)), [
                    'query' => ['idProperty' => 'email'],
                ])
            );
        } catch (ClientException $exception) {
            if (404 === $exception->getResponse()->getStatusCode()) {
                return null;
            }

            throw $exception;
        }

        return $this->getRecordId($data);
    }

    private function findCompanyId(Client $client, string $domain): ?string
    {
        if ('' === $domain) {
            return null;
        }

        [, $data] = $this->getJsonResponse(
            $client->post($this->getObjectEndpoint('companies/search'), [
                'json' => [
                    'filterGroups' => [['filters' => [[
                        'propertyName' => 'domain',
                        'operator' => 'EQ',
                        'value' => $domain,
                    ]]]],
                    'limit' => 2,
                ],
            ])
        );

        if (!\is_array($data->results ?? null)) {
            throw new IntegrationException('HubSpot returned an invalid company search response.');
        }

        if (\count($data->results) > 1) {
            throw new IntegrationException('Multiple HubSpot companies match the mapped domain.');
        }

        return $data->results ? $this->getRecordId($data->results[0]) : null;
    }

    private function saveRecord(Client $client, string $objectType, string $category, array $properties, ?string $id): string
    {
        $endpoint = $this->getObjectEndpoint($objectType);
        $options = ['json' => ['properties' => array_map(
            static fn (mixed $value): string => \is_bool($value) ? ($value ? 'true' : 'false') : (string) $value,
            $properties,
        )]];
        if (null === $id) {
            try {
                $response = $client->post($endpoint, $options);
            } catch (ClientException $exception) {
                // A contact may have been created between the email lookup and this write.
                if ('contacts' !== $objectType || 409 !== $exception->getResponse()->getStatusCode()) {
                    throw $exception;
                }

                $id = $this->findContactId($client, $properties['email'] ?? '');
                if (null === $id) {
                    throw $exception;
                }

                $response = $client->patch($endpoint.'/'.rawurlencode($id), $options);
            }
        } else {
            $response = $client->patch($endpoint.'/'.rawurlencode($id), $options);
        }

        $data = json_decode((string) $response->getBody());
        $recordId = $this->getRecordId($data);
        $this->logger->info(
            null === $id ? 'Created HubSpot '.$category : 'Updated HubSpot '.$category,
            ['recordId' => $recordId, 'activityReason' => null === $id ? ActivityContext::INTEGRATION_CREATED : ActivityContext::INTEGRATION_UPDATED],
        );
        $this->triggerAfterResponseEvent($category, $response);

        return $recordId;
    }

    private function associateRecords(Client $client, array $ids): void
    {
        $pairs = [['contacts', 'companies'], ['deals', 'contacts'], ['deals', 'companies']];
        foreach ($pairs as [$from, $to]) {
            if (!isset($ids[$from], $ids[$to])) {
                continue;
            }

            $endpoint = $this->getObjectEndpoint(\sprintf(
                '%s/%s/associations/default/%s/%s',
                self::ASSOCIATION_NAMES[$from],
                rawurlencode($ids[$from]),
                self::ASSOCIATION_NAMES[$to],
                rawurlencode($ids[$to]),
            ));
            [, $data] = $this->getJsonResponse($client->put($endpoint));

            if ('COMPLETE' !== ($data->status ?? null) || !empty($data->numErrors) || !empty($data->errors)) {
                throw new IntegrationException(\sprintf('HubSpot could not associate %s with %s.', $from, $to));
            }
        }
    }

    private function getObjectEndpoint(string $path): string
    {
        return $this->getEndpoint('objects/'.self::API_VERSION.'/'.$path);
    }

    private function getRecordId(mixed $data): string
    {
        $id = (string) ($data->id ?? '');
        if ('' === $id) {
            throw new IntegrationException('HubSpot did not return a record ID.');
        }

        return $id;
    }
}
