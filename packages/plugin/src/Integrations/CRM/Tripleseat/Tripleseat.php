<?php

namespace Solspace\Freeform\Integrations\CRM\Tripleseat;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\TransferException;
use GuzzleHttp\RequestOptions;
use Psr\Http\Message\ResponseInterface;
use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Attributes\Property\Edition;
use Solspace\Freeform\Attributes\Property\Flag;
use Solspace\Freeform\Attributes\Property\Implementations\FieldMapping\FieldMapItem;
use Solspace\Freeform\Attributes\Property\Implementations\FieldMapping\FieldMapping;
use Solspace\Freeform\Attributes\Property\Input;
use Solspace\Freeform\Attributes\Property\Input\Special\Properties\FieldMappingTransformer;
use Solspace\Freeform\Attributes\Property\Validators\Required;
use Solspace\Freeform\Attributes\Property\ValueTransformer;
use Solspace\Freeform\Attributes\Property\VisibilityFilter;
use Solspace\Freeform\Fields\Interfaces\OptionsInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Activity\ActivityContext;
use Solspace\Freeform\Library\Exceptions\Integrations\IntegrationException;
use Solspace\Freeform\Library\Integrations\DataObjects\FieldObject;
use Solspace\Freeform\Library\Integrations\Types\CRM\CRMIntegration;

#[Edition(Edition::PRO)]
#[Type(
    name: 'Tripleseat',
    type: Type::TYPE_CRM,
    readme: __DIR__.'/README.md',
    iconPath: __DIR__.'/icon.svg',
)]
class Tripleseat extends CRMIntegration
{
    protected const LOG_CATEGORY = 'Tripleseat';
    private const CATEGORY_LEAD = 'Lead';

    #[Required]
    #[Flag(self::FLAG_ENCRYPTED)]
    #[Flag(self::FLAG_GLOBAL_PROPERTY)]
    #[Flag(self::FLAG_ENV_SUGGEST)]
    #[Input\Text(
        label: 'Public API Key',
        instructions: 'Enter the public key from Tripleseat’s API settings or use an environment variable.',
        order: 1,
    )]
    protected string $publicKey = '';

    #[Flag(self::FLAG_GLOBAL_PROPERTY)]
    #[Input\Integer(
        label: 'Location ID',
        instructions: 'Required for Tripleseat accounts with multiple locations. Use a separate connection and form condition for each location.',
        order: 2,
        min: 1,
    )]
    protected ?int $locationId = null;

    #[Flag(self::FLAG_GLOBAL_PROPERTY)]
    #[Input\Integer(
        label: 'Lead Source ID',
        instructions: 'Enter the Tripleseat lead source ID to assign to leads from this connection.',
        order: 3,
        min: 1,
    )]
    protected ?int $leadSourceId = null;

    #[Flag(self::FLAG_INSTANCE_ONLY)]
    #[ValueTransformer(FieldMappingTransformer::class)]
    #[VisibilityFilter('Boolean(enabled)')]
    #[Input\Special\Properties\FieldMapping(
        instructions: 'Map fields to a Tripleseat lead. Guest-count ranges use the upper end and the original selection is added to Additional Information.',
        order: 1,
        source: 'api/integrations/crm/fields/'.self::CATEGORY_LEAD,
        parameterFields: ['id' => 'id'],
    )]
    protected ?FieldMapping $leadMapping = null;

    public function getApiRootUrl(): string
    {
        return 'https://api.tripleseat.com/v1';
    }

    public function checkConnection(Client $client): bool
    {
        $this->request($client, 'GET', '/locations.json');

        return true;
    }

    public function fetchFields(string $category, Client $client): array
    {
        if (self::CATEGORY_LEAD !== $category) {
            return [];
        }

        return [
            new FieldObject('first_name', 'First Name', FieldObject::TYPE_STRING, $category, true),
            new FieldObject('last_name', 'Last Name', FieldObject::TYPE_STRING, $category, true),
            new FieldObject('email_address', 'Email Address', FieldObject::TYPE_STRING, $category, true),
            new FieldObject('phone_number', 'Phone Number', FieldObject::TYPE_STRING, $category, true),
            new FieldObject('event_date', 'Event Date', FieldObject::TYPE_DATE, $category),
            new FieldObject('guest_count', 'Guest Count', FieldObject::TYPE_STRING, $category),
            new FieldObject('additional_information', 'Additional Information', FieldObject::TYPE_STRING, $category),
            new FieldObject('gdpr_consent_granted', 'Data Collection Consent', FieldObject::TYPE_STRING, $category),
        ];
    }

    public function push(Form $form, Client $client): void
    {
        $lead = $this->processMapping($form, $this->leadMapping, self::CATEGORY_LEAD);
        if (!$lead) {
            return;
        }

        foreach (['first_name', 'last_name', 'email_address', 'phone_number'] as $requiredField) {
            if ('' === trim((string) ($lead[$requiredField] ?? ''))) {
                throw new IntegrationException('Tripleseat requires a value for '.$requiredField.'.');
            }
        }

        $lead = array_filter($lead, static fn ($value) => null !== $value && '' !== $value);
        $dataCollectionConsent = $lead['gdpr_consent_granted'] ?? null;
        unset($lead['gdpr_consent_granted']);
        if (filter_var($dataCollectionConsent, \FILTER_VALIDATE_BOOLEAN)) {
            $lead['gdpr_consent_granted'] = 1;
        }

        if (isset($lead['guest_count'])) {
            $value = (string) $lead['guest_count'];
            $selection = $this->getGuestCountSelection($form, $value);
            $count = $this->parseGuestCount($selection) ?? $this->parseGuestCount($value);
            if (null === $count) {
                throw new IntegrationException('Tripleseat could not determine a guest count. Map a number, a range, or a number followed by +.');
            }

            $lead['guest_count'] = $count;
            $notes = trim($lead['additional_information'] ?? '');
            $lead['additional_information'] = ('' !== $notes ? $notes."\n\n" : '').'Guest count selection: '.$selection;
        }

        if ($this->locationId) {
            $lead['location_id'] = $this->locationId;
        }

        if ($this->leadSourceId) {
            $lead['lead_source_id'] = $this->leadSourceId;
        }

        $response = $this->request($client, 'POST', '/leads/create.json', [RequestOptions::JSON => ['lead' => $lead]]);
        $this->logger->info('Tripleseat lead created', ['activityReason' => ActivityContext::INTEGRATION_CREATED]);
        $this->triggerAfterResponseEvent(self::CATEGORY_LEAD, $response);
    }

    private function getGuestCountSelection(Form $form, string $value): string
    {
        foreach ($this->leadMapping ?? [] as $item) {
            if ('guest_count' !== $item->getSource() || FieldMapItem::TYPE_RELATION !== $item->getType()) {
                continue;
            }

            $field = $item->getField($form);
            if ($field instanceof OptionsInterface) {
                return $field->getOptions()->getOption($value)?->getLabel() ?: $value;
            }
        }

        return $value;
    }

    private function parseGuestCount(string $value): ?int
    {
        $number = '(?:[0-9]{1,3}(?:,[0-9]{3})+|[0-9]+)';
        if (!preg_match('/^\s*(?<first>'.$number.')(?:\s*(?:[-–—]|to)\s*(?<last>'.$number.')|\s*\+)?(?:\s+guests?)?\s*$/iu', $value, $matches)) {
            return null;
        }

        $first = (int) str_replace(',', '', $matches['first']);
        $last = (int) str_replace(',', '', $matches['last'] ?? $matches['first']);

        return max($first, $last);
    }

    private function request(Client $client, string $method, string $path, array $options = []): ResponseInterface
    {
        $key = trim((string) $this->getProcessedValue($this->publicKey));
        if ('' === $key) {
            throw new IntegrationException('The Tripleseat public API key is missing.');
        }

        try {
            $response = $client->request($method, $this->getEndpoint($path), $options + [
                RequestOptions::QUERY => ['public_key' => $key],
                RequestOptions::HTTP_ERRORS => false,
                RequestOptions::ALLOW_REDIRECTS => false,
                RequestOptions::CONNECT_TIMEOUT => 3,
                RequestOptions::TIMEOUT => 8,
            ]);
        } catch (TransferException) {
            throw new IntegrationException('Could not reach Tripleseat.');
        }

        $status = $response->getStatusCode();
        if ($status < 200 || $status >= 300) {
            throw new IntegrationException('Tripleseat returned HTTP '.$status.'.', $status);
        }

        $payload = json_decode((string) $response->getBody(), true);
        if (!\is_array($payload) || !empty($payload['errors']) || !empty($payload['error']) || false === ($payload['success'] ?? null)) {
            throw new IntegrationException('Tripleseat rejected the request or returned an invalid response.');
        }

        return $response;
    }
}
