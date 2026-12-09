<?php

namespace Solspace\Freeform\Integrations\EmailMarketing\Dotdigital\Versions;

use GuzzleHttp\Client;
use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Attributes\Property\Edition;
use Solspace\Freeform\Attributes\Property\Flag;
use Solspace\Freeform\Attributes\Property\Implementations\FieldMapping\FieldMapping;
use Solspace\Freeform\Attributes\Property\Input;
use Solspace\Freeform\Attributes\Property\Input\Special\Properties\FieldMappingTransformer;
use Solspace\Freeform\Attributes\Property\ValueTransformer;
use Solspace\Freeform\Attributes\Property\VisibilityFilter;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Integrations\EmailMarketing\Dotdigital\BaseDotdigitalIntegration;
use Solspace\Freeform\Library\Activity\ActivityContext;

#[Edition(Edition::PRO)]
#[Type(
    name: 'Dotdigital',
    type: Type::TYPE_EMAIL_MARKETING,
    version: 'v3',
    readme: __DIR__.'/../README-v3.md',
    iconPath: __DIR__.'/../icon.svg',
)]
class DotdigitalV3 extends BaseDotdigitalIntegration
{
    private const OPT_IN_TYPES = [
        'single' => 'Single',
        'double' => 'Double',
        'verifiedDouble' => 'Verified Double',
        'unknown' => 'Unknown',
    ];

    private const EMAIL_TYPES = [
        'plainText' => 'Plain Text',
        'html' => 'HTML',
    ];

    // Separate handles keep historically unused settings from affecting existing connections.
    #[VisibilityFilter('Boolean(enabled)')]
    #[Input\Select(
        label: 'Email Opt In Type',
        instructions: 'Choose which opt-in type to send to Dotdigital. Verified Double also allows a resubscription challenge.',
        order: 4,
        emptyOption: 'Do not send an opt-in type',
        options: self::OPT_IN_TYPES,
    )]
    protected string $emailChannelOptInType = '';

    #[VisibilityFilter('Boolean(enabled)')]
    #[Input\Select(
        label: 'Email Type',
        instructions: 'Choose which email format to send to Dotdigital.',
        order: 5,
        emptyOption: 'Do not send an email type',
        options: self::EMAIL_TYPES,
    )]
    protected string $emailChannelType = '';

    #[Flag(self::FLAG_INSTANCE_ONLY)]
    #[ValueTransformer(FieldMappingTransformer::class)]
    #[VisibilityFilter('Boolean(enabled)')]
    #[VisibilityFilter('Boolean(values.mailingList)')]
    #[Input\Special\Properties\FieldMapping(
        label: 'Contact Data',
        instructions: 'Map Freeform fields to Dotdigital contact data fields.',
        order: 6,
        source: 'api/integrations/email-marketing/fields/'.self::CATEGORY_CONTACT_DATA,
        parameterFields: [
            'id' => 'id',
            'values.mailingList' => 'mailingListId',
        ],
    )]
    protected ?FieldMapping $contactDataMapping = null;

    public function push(Form $form, Client $client): void
    {
        if (!$this->mailingList || !$this->emailField) {
            $this->logger->debug('Mailing list or email field not set. Skipping.', ['activityReason' => ActivityContext::INTEGRATION_NOT_CONFIGURED]);

            return;
        }

        $listId = $this->mailingList->getResourceId();
        if (!$listId) {
            $this->logger->debug('Mailing list ID not set. Skipping.', ['activityReason' => ActivityContext::INTEGRATION_NO_LIST]);

            return;
        }

        if ($this->optInField) {
            $optInValue = $form->get($this->optInField->getUid())->getValue();
            if (!$optInValue) {
                $this->logger->debug('Opt-in field used but not chosen. Skipping.', ['activityReason' => ActivityContext::INTEGRATION_NO_OPT_IN]);

                return;
            }
        }

        $email = $form->get($this->emailField->getUid())->getValue();
        if (!$email) {
            $this->logger->debug('Email field empty. Skipping.', ['activityReason' => ActivityContext::INTEGRATION_NO_EMAIL]);

            return;
        }

        $dataFieldsMap = [];
        $contactDataMapping = $this->processMapping($form, $this->contactDataMapping, self::CATEGORY_CONTACT_DATA);
        foreach ($contactDataMapping as $key => $value) {
            if (null === $value || '' === $value) {
                continue;
            }

            $dataFieldsMap[$key] = $value;
        }

        $email = strtolower($email);
        $encodedEmail = rawurlencode($email);

        $emailProperties = [
            'resubscribeOptions' => [
                'resubscribeWithNoChallenge' => 'verifiedDouble' !== $this->emailChannelOptInType,
            ],
        ];
        if (isset(self::OPT_IN_TYPES[$this->emailChannelOptInType])) {
            $emailProperties['optInType'] = $this->emailChannelOptInType;
        }

        if (isset(self::EMAIL_TYPES[$this->emailChannelType])) {
            $emailProperties['emailType'] = $this->emailChannelType;
        }

        $contactData = [
            'identifiers' => [
                'email' => $email,
            ],
            'dataFields' => $dataFieldsMap ?: new \stdClass(),
            'lists' => [
                (int) $listId,
            ],
            'channelProperties' => [
                'email' => $emailProperties,
            ],
        ];

        $this->logger->debug('Contact Data', $contactData);

        $response = $client->patch(
            $this->getEndpoint("/contacts/v3/email/{$encodedEmail}?merge-option=overwrite-if-not-empty"),
            ['json' => $contactData],
        );

        $this->logger->info('Contact imported/updated', ['email' => $email, 'activityReason' => ActivityContext::INTEGRATION_SAVED]);
        $this->logger->debug('Contact Mapping', $contactDataMapping);

        $this->triggerAfterResponseEvent(self::CATEGORY_CONTACT_DATA, $response);
    }
}
