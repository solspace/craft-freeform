<?php

namespace Solspace\Freeform\Integrations\Webhooks\Generic;

use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Attributes\Property\Edition;
use Solspace\Freeform\Fields\Implementations\FileUploadField;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Collections\FieldCollection;
use Solspace\Freeform\Library\Helpers\GuzzleHelper;
use Solspace\Freeform\Library\Integrations\Types\Webhooks\WebhookIntegration;

#[Edition(Edition::PRO)]
#[Type(
    name: 'Generic Webhook',
    type: Type::TYPE_WEBHOOKS,
    readme: __DIR__.'/README.md',
    iconPath: __DIR__.'/icon.svg',
)]
class Generic extends WebhookIntegration
{
    public function trigger(Form $form): void
    {
        $submission = $form->getSubmission();
        $json = [
            'form' => [
                'id' => $form->getId(),
                'name' => $form->getName(),
                'handle' => $form->getHandle(),
                'color' => $form->getColor(),
                'description' => $form->getDescription(),
                'returnUrl' => $form->getReturnUrl(),
            ],
        ];

        if ($submission) {
            $json['id'] = $submission->id;
            $json['dateCreated'] = $submission->dateCreated;
            $json['uid'] = $submission->uid;
            $json['token'] = $submission->token;
        }

        foreach ($this->getFields($form) as $field) {
            $value = $field->getValue();
            if ($field instanceof FileUploadField) {
                $value = Freeform::getInstance()->files->getAssetMetadataFromIds($value);
            }

            $json[$field->getHandle()] = $value;
        }

        $client = GuzzleHelper::client();
        $client->post($this->getUrl(), ['json' => $json]);

        $this->logger->info('Webhook triggered', ['form' => $form->getHandle(), 'submission' => $submission->id]);
        $this->logger->debug('With Payload', $json);
    }

    private function getFields(Form $form): FieldCollection
    {
        $fields = $form->getSubmission()?->getFieldCollection() ?? $form->getLayout()->getFields();

        return $fields->getStorableFields();
    }
}
