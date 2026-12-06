<?php

namespace Solspace\Freeform\Integrations\CRM\Pipedrive\Versions;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Attributes\Property\Edition;
use Solspace\Freeform\Attributes\Property\Implementations\FieldMapping\FieldMapping;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Integrations\CRM\Pipedrive\BasePipedriveIntegration;
use Solspace\Freeform\Integrations\CRM\Pipedrive\PipedriveV2Fields;
use Solspace\Freeform\Library\Activity\ActivityContext;
use Solspace\Freeform\Library\Exceptions\Integrations\IntegrationException;

#[Edition(Edition::PRO)]
#[Type(
    name: 'Pipedrive',
    type: Type::TYPE_CRM,
    version: 'v2',
    readme: __DIR__.'/../README-v2.md',
    iconPath: __DIR__.'/../icon.svg',
)]
class PipedriveV2 extends BasePipedriveIntegration
{
    protected const API_VERSION = 'v2';

    private array $fieldDefinitions = [];

    public function fetchFields(string $category, Client $client): array
    {
        if (self::CATEGORY_LEAD === $category) {
            return parent::fetchFields($category, $client);
        }

        $path = match ($category) {
            self::CATEGORY_PERSON => '/personFields',
            self::CATEGORY_ORGANIZATION => '/organizationFields',
            self::CATEGORY_DEAL => '/dealFields',
        };
        $url = $this->getEndpoint($path);
        $query = ['include_fields' => 'required_fields', 'limit' => 500];
        $fields = [];

        do {
            try {
                $response = $client->get($url, ['query' => $query]);
            } catch (ClientException $exception) {
                $response = $exception->getResponse();
                $error = json_decode((string) $response->getBody(), true)['error'] ?? null;
                if (!isset($query['include_fields']) || 403 !== $response->getStatusCode()
                    || "Including 'required_fields' is not allowed as the feature is disabled." !== $error) {
                    throw $exception;
                }

                // Pipedrive plans without required fields can still list the field definitions.
                unset($query['include_fields']);
                $response = $client->get($url, ['query' => $query]);
            }
            $json = json_decode((string) $response->getBody(), true);
            if (true !== ($json['success'] ?? null) || !\is_array($json['data'] ?? null)) {
                throw new IntegrationException('Could not fetch Pipedrive fields for '.$category);
            }

            $fields = array_merge($fields, $json['data']);
            $cursor = $json['additional_data']['next_cursor'] ?? null;
            $query['cursor'] = $cursor;
        } while (\is_string($cursor) && '' !== $cursor);

        return PipedriveV2Fields::define($category, $fields);
    }

    public function push(Form $form, Client $client): void
    {
        $this->fieldDefinitions = [];

        $organizationId = $this->processOrganization($form, $client);
        $personId = $this->processPerson($form, $client, $organizationId);
        $this->processLeads($form, $client, $personId, $organizationId);
        $this->processDeal($form, $client, $personId, $organizationId);
    }

    protected function getProcessableFields(string $category): array
    {
        return $this->fieldDefinitions[$category] ??= parent::getProcessableFields($category);
    }

    private function processOrganization(Form $form, Client $client): ?int
    {
        $payload = $this->getPayload($form, $this->mapOrganization, $this->organizationMapping, self::CATEGORY_ORGANIZATION);
        if (!$payload) {
            return null;
        }

        $existingId = $this->findDuplicate($client, 'organization', 'name', [$payload['name'] ?? null]);
        if (null !== $existingId) {
            return $existingId;
        }

        return $this->writeEntity($client, 'POST', '/organizations', self::CATEGORY_ORGANIZATION, $payload);
    }

    private function processPerson(Form $form, Client $client, ?int $organizationId): ?int
    {
        $payload = $this->getPayload($form, $this->mapPerson, $this->personMapping, self::CATEGORY_PERSON);
        if (!$payload) {
            return null;
        }

        if ($organizationId) {
            $payload['org_id'] = $organizationId;
        }

        if (isset($payload['name'])) {
            unset($payload['first_name'], $payload['last_name']);
        }

        $existingId = $this->findDuplicate($client, 'person', 'email', array_column($payload['emails'] ?? [], 'value'));
        if (null !== $existingId) {
            unset($payload['emails']);

            if (!$payload) {
                return $existingId;
            }

            return $this->writeEntity($client, 'PATCH', '/persons/'.$existingId, self::CATEGORY_PERSON, $payload);
        }

        return $this->writeEntity($client, 'POST', '/persons', self::CATEGORY_PERSON, $payload);
    }

    private function processDeal(Form $form, Client $client, ?int $personId, ?int $organizationId): void
    {
        $payload = $this->getPayload($form, $this->mapDeals, $this->dealMapping, self::CATEGORY_DEAL);
        if (!$payload) {
            return;
        }

        $payload = array_replace($payload, array_filter([
            'stage_id' => $this->getStageId(),
            'person_id' => $personId,
            'org_id' => $organizationId,
        ]));
        $note = $payload['note'] ?? null;
        unset($payload['note']);

        $dealId = $this->writeEntity($client, 'POST', '/deals', self::CATEGORY_DEAL, $payload);

        if (null !== $note && '' !== $note) {
            $this->addNote($client, [
                'content' => $note,
                'deal_id' => $dealId,
                'pinned_to_deal_flag' => '1',
            ]);
        }
    }

    private function getPayload(Form $form, bool $enabled, ?FieldMapping $mapping, string $category): array
    {
        if (!$enabled) {
            $this->logger->debug('No '.$category.' mapped, skipping.', ['activityReason' => ActivityContext::INTEGRATION_NO_MAPPING]);

            return [];
        }

        $values = $this->processMapping($form, $mapping, $category);
        if (!$values) {
            return [];
        }

        $payload = PipedriveV2Fields::payload($values, $this->getProcessableFields($category));
        $userId = $this->getUserId();
        if ($payload && $userId) {
            $payload['owner_id'] = $userId;
        }

        return $payload;
    }

    private function writeEntity(Client $client, string $method, string $path, string $category, array $payload): int
    {
        $response = $client->request($method, $this->getEndpoint($path), ['json' => $payload]);
        $json = json_decode((string) $response->getBody(), true);
        $this->triggerAfterResponseEvent($category, $response);

        $id = $json['data']['id'] ?? null;
        if (true !== ($json['success'] ?? null) || !\is_int($id) || $id <= 0) {
            throw new IntegrationException('Pipedrive did not return an ID for '.$category);
        }

        $updated = 'PATCH' === $method;
        $this->logger->info($category.($updated ? ' updated' : ' created'), [
            'id' => $id,
            'activityReason' => $updated ? ActivityContext::INTEGRATION_UPDATED : ActivityContext::INTEGRATION_CREATED,
        ]);

        return $id;
    }

    private function findDuplicate(Client $client, string $type, string $field, array $terms): ?int
    {
        if (!$this->isDetectDuplicates()) {
            return null;
        }

        foreach ($terms as $term) {
            if (!\is_string($term) || '' === $term) {
                continue;
            }

            $response = $client->get($this->getEndpoint('/itemSearch'), ['query' => [
                'term' => $term,
                'item_types' => $type,
                'fields' => $field,
                'exact_match' => 'true',
                'limit' => 1,
            ]]);

            $json = json_decode((string) $response->getBody(), true);
            if (true !== ($json['success'] ?? null) || !\is_array($json['data']['items'] ?? null)) {
                throw new IntegrationException('Could not search Pipedrive for an existing '.$type);
            }

            if ([] === $json['data']['items']) {
                continue;
            }

            $id = $json['data']['items'][0]['item']['id'] ?? null;
            if (!\is_int($id) || $id <= 0) {
                throw new IntegrationException('Pipedrive duplicate search did not return an ID');
            }

            return $id;
        }

        return null;
    }
}
