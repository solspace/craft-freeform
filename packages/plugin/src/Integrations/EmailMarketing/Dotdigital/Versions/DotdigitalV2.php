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
    version: 'v2',
    readme: __DIR__.'/../README.md',
    iconPath: __DIR__.'/../icon.svg',
    settingsWarning: 'Dotdigital has deprecated the contact endpoint used by v2. Choose Dotdigital v3 for new connections. Review the subscription differences in Show Instructions before switching.',
)]
class DotdigitalV2 extends BaseDotdigitalIntegration
{
    #[VisibilityFilter('Boolean(enabled)')]
    #[Input\ButtonGroup(
        label: 'Email Opt In Type',
        instructions: 'Choose how email opt-in is recorded and confirmed.',
        order: 4,
        options: [
            'Single' => 'Single',
            'Double' => 'Double',
            'VerifiedDouble' => 'Verified Double',
        ],
    )]
    protected string $optInType = 'VerifiedDouble';

    #[VisibilityFilter('Boolean(enabled)')]
    #[Input\ButtonGroup(
        label: 'Email Type',
        order: 5,
        options: [
            'PlainText' => 'Plain Text',
            'Html' => 'HTML',
        ],
    )]
    protected string $emailType = 'Html';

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

        $email = strtolower($email);

        $contactData = [
            'email' => $email,
            'optInType' => $this->getOptInType(),
            'emailType' => $this->getEmailType(),
            'dataFields' => [],
        ];

        $contactDataMapping = $this->processMapping($form, $this->contactDataMapping, self::CATEGORY_CONTACT_DATA);
        foreach ($contactDataMapping as $key => $value) {
            $contactData['dataFields'][] = [
                'key' => $key,
                'value' => $value,
            ];
        }

        $response = $client->post(
            $this->getEndpoint('/v2/address-books/'.$listId.'/contacts'),
            ['json' => $contactData],
        );

        $this->logger->info('New Contact created', ['email' => $email, 'activityReason' => ActivityContext::INTEGRATION_CREATED]);
        $this->logger->debug('With Mapping', $contactDataMapping);

        $this->triggerAfterResponseEvent(self::CATEGORY_CONTACT_DATA, $response);
    }
}
