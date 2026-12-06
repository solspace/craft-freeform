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

namespace Solspace\Freeform\Integrations\CRM\Pipedrive\Versions;

use GuzzleHttp\Client;
use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Attributes\Property\Edition;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Integrations\CRM\Pipedrive\BasePipedriveIntegration;
use Solspace\Freeform\Library\Activity\ActivityContext;

#[Edition(Edition::PRO)]
#[Type(
    name: 'Pipedrive',
    type: Type::TYPE_CRM,
    version: 'v1',
    readme: __DIR__.'/../README.md',
    iconPath: __DIR__.'/../icon.svg',
    settingsWarning: 'Pipedrive has ended support for selected API v1 endpoints used by this connection.',
    settingsWarningInstructions: 'switch-existing-connection',
    settingsWarningReplacement: 'PipedriveV2',
)]
class PipedriveV1 extends BasePipedriveIntegration
{
    protected const API_VERSION = 'v1';

    private ?int $organizationId = null;

    private ?int $personId = null;

    private ?int $dealId = null;

    public function push(Form $form, Client $client): void
    {
        $this->processOrganization($form, $client);
        $this->processPerson($form, $client);
        $this->processLeads($form, $client, $this->personId, $this->organizationId);
        $this->processDeals($form, $client);
    }

    private function processOrganization(Form $form, Client $client): void
    {
        if (!$this->mapOrganization) {
            $this->logger->debug('No Organization mapped, skipping.', ['activityReason' => ActivityContext::INTEGRATION_NO_MAPPING]);

            return;
        }

        $mapping = $this->processMapping($form, $this->organizationMapping, self::CATEGORY_ORGANIZATION);
        if (!$mapping) {
            return;
        }

        $userId = $this->getUserId();
        if ($userId) {
            $mapping['owner_id'] = $userId;
        }

        $organizationId = $this->searchForDuplicate(
            $client,
            ['name' => $mapping['name'] ?? null],
            'organization',
        );

        if ($organizationId) {
            $this->organizationId = $organizationId;
        }

        $response = $client->post(
            $this->getEndpoint('/organizations'),
            ['json' => $mapping],
        );

        $this->triggerAfterResponseEvent(self::CATEGORY_ORGANIZATION, $response);

        $json = json_decode((string) $response->getBody(), false);

        if (isset($json->data->id)) {
            $this->organizationId = (int) $json->data->id;
            $this->logger->info('New Organization created', ['id' => $this->organizationId, 'activityReason' => ActivityContext::INTEGRATION_CREATED]);
            $this->logger->debug('With Mapping', $mapping);
        }
    }

    private function processPerson(Form $form, Client $client): void
    {
        if (!$this->mapPerson) {
            $this->logger->debug('No Person mapped, skipping.', ['activityReason' => ActivityContext::INTEGRATION_NO_MAPPING]);

            return;
        }

        $mapping = $this->processMapping($form, $this->personMapping, self::CATEGORY_PERSON);
        if (!$mapping) {
            return;
        }

        $personId = $this->searchForDuplicate(
            $client,
            ['email' => $mapping['email'] ?? null],
            'person',
        );

        $userId = $this->getUserId();
        if ($userId) {
            $mapping['owner_id'] = $userId;
        }

        if ($this->organizationId) {
            $mapping['org_id'] = $this->organizationId;
        }

        if ($personId) {
            unset($mapping['email']);

            $response = $client->put(
                $this->getEndpoint('/persons/'.$personId),
                ['json' => $mapping],
            );

            $this->logger->info('Existing Person updated', ['id' => $personId, 'activityReason' => ActivityContext::INTEGRATION_UPDATED]);
            $this->logger->debug('With Mapping', $mapping);
        } else {
            [$response, $json] = $this->getJsonResponse($client->post(
                $this->getEndpoint('/persons'),
                ['json' => $mapping],
            ));

            $this->logger->info('New Person created', ['id' => $json?->data?->id, 'activityReason' => ActivityContext::INTEGRATION_CREATED]);
            $this->logger->debug('With Mapping', $mapping);
        }

        $this->triggerAfterResponseEvent(self::CATEGORY_PERSON, $response);

        $json = json_decode((string) $response->getBody(), false);

        if (isset($json->data->id)) {
            $this->personId = (int) $json->data->id;
        }
    }

    private function processDeals(Form $form, Client $client): void
    {
        if (!$this->mapDeals) {
            $this->logger->debug('No Deal mapped, skipping.', ['activityReason' => ActivityContext::INTEGRATION_NO_MAPPING]);

            return;
        }

        $mapping = $this->processMapping($form, $this->dealMapping, self::CATEGORY_DEAL);
        if (!$mapping) {
            return;
        }

        $userId = $this->getUserId();
        if ($userId) {
            $mapping['user_id'] = $userId;
        }

        $stageId = $this->getStageId();
        if ($stageId) {
            $mapping['stage_id'] = $stageId;
        }

        if ($this->personId) {
            $mapping['person_id'] = $this->personId;
        }

        if ($this->organizationId) {
            $mapping['org_id'] = $this->organizationId;
        }

        $note = $mapping['note'] ?? false;
        unset($mapping['note']);

        $response = $client->post(
            $this->getEndpoint('/deals'),
            ['json' => $mapping],
        );

        $this->triggerAfterResponseEvent(self::CATEGORY_DEAL, $response);

        $json = json_decode((string) $response->getBody(), false);

        if (isset($json->data->id)) {
            $this->dealId = (int) $json->data->id;
            $this->logger->info('New Deal created', ['id' => $this->dealId, 'activityReason' => ActivityContext::INTEGRATION_CREATED]);
            $this->logger->debug('With Mapping', $mapping);
        }

        if (!empty($note)) {
            $json = [
                'content' => $note,
                'deal_id' => $this->dealId,
                'pinned_to_deal_flag' => '1',
            ];

            $this->addNote($client, $json);
        }
    }

    private function searchForDuplicate(Client $client, array $terms, string $type): ?int
    {
        if (!$this->isDetectDuplicates()) {
            return null;
        }

        foreach ($terms as $field => $searchTerms) {
            if (!\is_array($searchTerms)) {
                $searchTerms = [$searchTerms];
            }

            foreach ($searchTerms as $term) {
                if (\strlen($term) < 2) {
                    continue;
                }

                $response = $client->get(
                    $this->getEndpoint('/itemSearch'),
                    [
                        'query' => [
                            'term' => $term,
                            'item_types' => $type,
                            'fields' => $field,
                            'exact_match' => true,
                            'limit' => 1,
                        ],
                    ]
                );

                $json = json_decode((string) $response->getBody(), false);
                if (\count($json->data->items) > 0) {
                    return (int) $json->data->items[0]->item->id;
                }
            }
        }

        return null;
    }
}
