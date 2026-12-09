<?php

namespace Solspace\Freeform\Integrations\Webhooks\Slack;

use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Attributes\Property\Edition;
use Solspace\Freeform\Attributes\Property\Input\TextArea;
use Solspace\Freeform\Attributes\Property\Validators\Required;
use Solspace\Freeform\Attributes\Property\VisibilityFilter;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\GuzzleHelper;
use Solspace\Freeform\Library\Integrations\Types\Webhooks\WebhookIntegration;
use Solspace\Freeform\Library\Logging\FreeformLogger;

use function CraftCms\Cms\renderString;

#[Edition(Edition::PRO)]
#[Type(
    name: 'Slack',
    type: Type::TYPE_WEBHOOKS,
    readme: __DIR__.'/README.md',
    iconPath: __DIR__.'/icon.svg',
)]
class Slack extends WebhookIntegration
{
    #[VisibilityFilter('Boolean(enabled)')]
    #[Required]
    #[TextArea(
        label: 'Message',
        instructions: 'The message to send to Slack. You can use Twig syntax to render dynamic content.',
        placeholder: 'A new submission has been received for {{ form.name }}',
        rows: 10,
    )]
    protected string $message = '';

    public function trigger(Form $form): void
    {
        $submission = $form->getSubmission();

        $message = $this->message;
        $message = renderString($message, [
            'form' => $form,
            'submission' => $submission,
        ]);

        if (!$message) {
            Freeform::getInstance()
                ->logger
                ->getLogger(FreeformLogger::WEBHOOKS_INTEGRATION)
                ->warning('Slack integration has no message set')
            ;

            return;
        }

        $client = GuzzleHelper::client();
        $client->post($this->getUrl(), ['json' => ['text' => $message]]);

        $this->logger->info('Slack webhook triggered', ['form' => $form->getHandle(), 'submission' => $submission->id]);
        $this->logger->debug('With Payload', ['text' => $message]);
    }
}
