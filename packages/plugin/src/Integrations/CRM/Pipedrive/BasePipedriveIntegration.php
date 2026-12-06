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

namespace Solspace\Freeform\Integrations\CRM\Pipedrive;

use GuzzleHttp\Client;
use Solspace\Freeform\Attributes\Property\Delimiter;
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
use Solspace\Freeform\Library\Integrations\OAuth\OAuth2ConnectorInterface;
use Solspace\Freeform\Library\Integrations\OAuth\OAuth2RefreshTokenInterface;
use Solspace\Freeform\Library\Integrations\OAuth\OAuth2RefreshTokenTrait;
use Solspace\Freeform\Library\Integrations\OAuth\OAuth2Trait;
use Solspace\Freeform\Library\Integrations\Types\CRM\CRMIntegration;

abstract class BasePipedriveIntegration extends CRMIntegration implements OAuth2ConnectorInterface, OAuth2RefreshTokenInterface, PipedriveIntegrationInterface
{
    use OAuth2RefreshTokenTrait;
    use OAuth2Trait;

    protected const API_VERSION = 'v1';

    protected const LOG_CATEGORY = 'Pipedrive';

    protected const CATEGORY_LEAD = 'Lead';

    protected const CATEGORY_DEAL = 'Deal';

    protected const CATEGORY_ORGANIZATION = 'Organization';

    protected const CATEGORY_PERSON = 'Person';

    #[Flag(self::FLAG_INTERNAL)]
    #[Input\Hidden]
    protected string $apiDomain = '';

    #[Flag(self::FLAG_GLOBAL_PROPERTY)]
    #[Flag(self::FLAG_ENV_SUGGEST)]
    #[Input\Text(
        label: 'User ID',
        instructions: 'Enter the Pipedrive User ID you want to assign to new objects.',
        order: 1,
    )]
    protected ?int $userId = null;

    #[Flag(self::FLAG_GLOBAL_PROPERTY)]
    #[Input\BooleanEnv(
        instructions: 'Enable this setting to prevent creation of organizations or persons with overlapping names and/or email addresses.',
        order: 2,
    )]
    protected string $detectDuplicates = 'false';

    // ==========================================
    //                   Leads
    // ==========================================

    #[Flag(self::FLAG_INSTANCE_ONLY)]
    #[VisibilityFilter('Boolean(enabled)')]
    #[Delimiter('Leads')]
    #[Input\Boolean(
        label: 'Map to Leads',
        instructions: 'Should map to the Leads endpoint.',
        order: 3,
    )]
    protected bool $mapLeads = false;

    #[Flag(self::FLAG_INSTANCE_ONLY)]
    #[ValueTransformer(FieldMappingTransformer::class)]
    #[VisibilityFilter('Boolean(enabled)')]
    #[VisibilityFilter('Boolean(values.mapLeads)')]
    #[Input\Special\Properties\FieldMapping(
        instructions: 'Select the Freeform fields to be mapped to the applicable Pipedrive Lead fields',
        order: 4,
        source: 'api/integrations/crm/fields/'.self::CATEGORY_LEAD,
        parameterFields: ['id' => 'id'],
    )]
    protected ?FieldMapping $leadMapping = null;

    // ==========================================
    //                   Deals
    // ==========================================

    #[Flag(self::FLAG_INSTANCE_ONLY)]
    #[VisibilityFilter('Boolean(enabled)')]
    #[Delimiter('Deals')]
    #[Input\Boolean(
        label: 'Map to Deals',
        instructions: 'Should map to the Deals endpoint.',
        order: 5,
    )]
    protected bool $mapDeals = false;

    #[Flag(self::FLAG_INSTANCE_ONLY)]
    #[ValueTransformer(FieldMappingTransformer::class)]
    #[VisibilityFilter('Boolean(enabled)')]
    #[VisibilityFilter('Boolean(values.mapDeals)')]
    #[Input\Special\Properties\FieldMapping(
        instructions: 'Select the Freeform fields to be mapped to the applicable Pipedrive Deal fields',
        order: 6,
        source: 'api/integrations/crm/fields/'.self::CATEGORY_DEAL,
        parameterFields: ['id' => 'id'],
    )]
    protected ?FieldMapping $dealMapping = null;

    // ==========================================
    //                 Stage ID
    // ==========================================

    #[Flag(self::FLAG_INSTANCE_ONLY)]
    #[VisibilityFilter('Boolean(enabled)')]
    #[VisibilityFilter('Boolean(values.mapDeals)')]
    #[Input\Text(
        label: 'Stage ID',
        instructions: 'Enter the Pipedrive Stage ID you want the deal to be placed in.',
        order: 7,
    )]
    protected ?int $stageId = null;

    // ==========================================
    //               Organization
    // ==========================================

    #[Flag(self::FLAG_INSTANCE_ONLY)]
    #[VisibilityFilter('Boolean(enabled)')]
    #[Delimiter('Organizations')]
    #[Input\Boolean(
        label: 'Map to Organization',
        instructions: 'Should map to the Organization endpoint.',
        order: 8,
    )]
    protected bool $mapOrganization = false;

    #[Flag(self::FLAG_INSTANCE_ONLY)]
    #[ValueTransformer(FieldMappingTransformer::class)]
    #[VisibilityFilter('Boolean(enabled)')]
    #[VisibilityFilter('Boolean(values.mapOrganization)')]
    #[Input\Special\Properties\FieldMapping(
        instructions: 'Select the Freeform fields to be mapped to the applicable Pipedrive Organization fields',
        order: 9,
        source: 'api/integrations/crm/fields/'.self::CATEGORY_ORGANIZATION,
        parameterFields: ['id' => 'id'],
    )]
    protected ?FieldMapping $organizationMapping = null;

    // ==========================================
    //                 Person
    // ==========================================

    #[Flag(self::FLAG_INSTANCE_ONLY)]
    #[VisibilityFilter('Boolean(enabled)')]
    #[Delimiter('Persons')]
    #[Input\Boolean(
        label: 'Map to Person',
        instructions: 'Should map to the Person endpoint.',
        order: 10,
    )]
    protected bool $mapPerson = false;

    #[Flag(self::FLAG_INSTANCE_ONLY)]
    #[ValueTransformer(FieldMappingTransformer::class)]
    #[VisibilityFilter('Boolean(enabled)')]
    #[VisibilityFilter('Boolean(values.mapPerson)')]
    #[Input\Special\Properties\FieldMapping(
        instructions: 'Select the Freeform fields to be mapped to the applicable Pipedrive Person fields',
        order: 11,
        source: 'api/integrations/crm/fields/'.self::CATEGORY_PERSON,
        parameterFields: ['id' => 'id'],
    )]
    protected ?FieldMapping $personMapping = null;

    public function getApiRootUrl(): string
    {
        return $this->getApiDomainRoot().'/api/'.static::API_VERSION;
    }

    public function checkConnection(Client $client): bool
    {
        $response = $client->get($this->getLegacyEndpoint('/users/me'));
        $json = json_decode((string) $response->getBody(), false);

        return isset($json->success) && true === $json->success;
    }

    public function getAuthorizeUrl(): string
    {
        return 'https://oauth.pipedrive.com/oauth/authorize';
    }

    public function getAccessTokenUrl(): string
    {
        return 'https://oauth.pipedrive.com/oauth/token';
    }

    public function getApiDomain(): ?string
    {
        return $this->apiDomain;
    }

    public function setApiDomain(?string $apiDomain): self
    {
        $this->apiDomain = $apiDomain;

        return $this;
    }

    public function fetchFields(string $category, Client $client): array
    {
        $segment = match ($category) {
            self::CATEGORY_PERSON => '/personFields',
            self::CATEGORY_ORGANIZATION => '/organizationFields',
            self::CATEGORY_LEAD, self::CATEGORY_DEAL => '/dealFields',
        };

        $response = $client->get($this->getLegacyEndpoint($segment));
        $json = json_decode((string) $response->getBody());

        if (!isset($json->success) || !$json->success) {
            throw new IntegrationException('Could not fetch fields for '.$category);
        }

        $requiredFields = ['name', 'title'];

        $fieldList = [];

        foreach ($json->data as $field) {
            $type = match ($field->field_type) {
                'varchar', 'varchar_auto', 'text', 'date', 'time', 'timerange', 'daterange' => FieldObject::TYPE_STRING,
                'int', 'double', 'monetary', 'user', 'org', 'people' => FieldObject::TYPE_NUMERIC,
                'set', 'phone' => FieldObject::TYPE_ARRAY,
                'enum' => 'enum',
                default => null,
            };

            $options = null;
            if (isset($field->options) && \is_array($field->options)) {
                $options = [];
                foreach ($field->options as $option) {
                    $options[] = [
                        'key' => $option->id,
                        'label' => $option->label,
                    ];
                }
            }

            if (null === $type) {
                continue;
            }

            $required = (bool) $field->mandatory_flag;
            if (\in_array($field->key, $requiredFields, true)) {
                $required = true;
            }

            $fieldList[] = new FieldObject(
                $field->key,
                $field->name,
                $type,
                $category,
                $required,
                $options,
            );
        }

        if (self::CATEGORY_ORGANIZATION === $category) {
            $fieldList[] = new FieldObject('address', 'Address', FieldObject::TYPE_STRING, $category, false);
        }

        if (self::CATEGORY_DEAL === $category || self::CATEGORY_LEAD === $category) {
            $fieldList[] = new FieldObject('note', 'Note', FieldObject::TYPE_STRING, $category, false);
        }

        return $fieldList;
    }

    protected function getLegacyEndpoint(string $path): string
    {
        return $this->getApiDomainRoot().'/api/v1'.$path;
    }

    protected function getUserId(): ?int
    {
        return $this->getProcessedValue($this->userId);
    }

    protected function isDetectDuplicates(): bool
    {
        return $this->getProcessedBoolean($this->detectDuplicates);
    }

    protected function getStageId(): ?int
    {
        return $this->getProcessedValue($this->stageId);
    }

    protected function processLeads(Form $form, Client $client, ?int $personId, ?int $organizationId): void
    {
        if (!$this->mapLeads) {
            $this->logger->debug('No Lead mapped, skipping.', ['activityReason' => ActivityContext::INTEGRATION_NO_MAPPING]);

            return;
        }

        $mapping = $this->processMapping($form, $this->leadMapping, self::CATEGORY_LEAD);
        if (!$mapping) {
            return;
        }

        $userId = $this->getUserId();
        if ($userId) {
            $mapping['owner_id'] = $userId;
        }

        if ($personId) {
            $mapping['person_id'] = $personId;
        }

        if ($organizationId) {
            $mapping['organization_id'] = $organizationId;
        }

        $value = new \stdClass();
        $value->amount = $mapping['value'] ?? 0;
        $value->currency = $mapping['currency'] ?? 'USD';

        unset($mapping['currency']);

        $mapping['value'] = $value->amount ? $value : null;

        $note = $mapping['note'] ?? false;
        unset($mapping['note']);

        $response = $client->post(
            $this->getLegacyEndpoint('/leads'),
            ['json' => $mapping],
        );

        $this->triggerAfterResponseEvent(self::CATEGORY_LEAD, $response);

        $json = json_decode((string) $response->getBody(), false);

        $leadId = $json->data->id ?? null;
        if (null !== $leadId) {
            $this->logger->info('New Lead created', ['id' => $leadId, 'activityReason' => ActivityContext::INTEGRATION_CREATED]);
            $this->logger->debug('With Mapping', $mapping);
        }

        if (!empty($note)) {
            $json = [
                'content' => $note,
                'lead_id' => $leadId,
                'pinned_to_lead_flag' => '1',
            ];

            $this->addNote($client, $json);
        }
    }

    protected function addNote(Client $client, array $json): void
    {
        $response = $client->post(
            $this->getLegacyEndpoint('/notes'),
            ['json' => $json],
        );

        $this->logger->info('Note added to entity', ['response' => $json, 'activityReason' => ActivityContext::INTEGRATION_CREATED]);

        $this->triggerAfterResponseEvent('note', $response);
    }

    private function getApiDomainRoot(): string
    {
        return rtrim($this->getApiDomain() ?: 'https://api.pipedrive.com', '/');
    }
}
