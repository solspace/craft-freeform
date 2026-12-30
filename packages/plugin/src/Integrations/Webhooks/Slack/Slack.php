<?php

namespace Solspace\Freeform\Integrations\Webhooks\Slack;

use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Attributes\Property\Edition;
use Solspace\Freeform\Attributes\Property\Flag;
use Solspace\Freeform\Attributes\Property\Input\Boolean;
use Solspace\Freeform\Attributes\Property\Input\TextArea;
use Solspace\Freeform\Attributes\Property\Validators\Required;
use Solspace\Freeform\Attributes\Property\VisibilityFilter;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Integrations\Types\Webhooks\WebhookIntegration;
use Solspace\Freeform\Library\Logging\FreeformLogger;
use Solspace\Freeform\Library\Templates\BasicTwig;
use Solspace\Freeform\Library\Templates\FormTemplateTwig;

#[Edition(Edition::PRO)]
#[Type(
    name: 'Slack',
    type: Type::TYPE_WEBHOOKS,
    readme: __DIR__.'/README.md',
    iconPath: __DIR__.'/icon.svg',
)]
class Slack extends WebhookIntegration
{
    public const ADVANCED_TWIG = 'allowAdvancedSlackTwig';

    #[Flag(self::FLAG_GLOBAL_PROPERTY)]
    #[Flag(Flag::ADMIN_SENSITIVE)]
    #[VisibilityFilter('Boolean(context.config.metadata.freeform.canManageAdvancedSlackTwig)')]
    #[Boolean(
        label: 'Allow advanced Craft Twig',
        instructions: 'Lets Slack messages use Craft functions and queries. Enable only for trusted message templates that need this access. Standard form and submission variables work with either setting.',
        order: 1,
    )]
    protected bool $allowAdvancedSlackTwig = false;

    #[VisibilityFilter('Boolean(enabled)')]
    #[Required]
    #[TextArea(
        label: 'Message',
        instructions: 'The message to send to Slack. You can use Twig syntax to render dynamic content.',
        placeholder: 'A new submission has been received for {{ form.name }}',
        rows: 10,
        order: 2,
    )]
    #[Flag('twig-diagnostics:sandbox')]
    protected string $message = '';

    public function setAdvancedTwigEnabled(bool $enabled): void
    {
        $this->allowAdvancedSlackTwig = $enabled;
    }

    public function onBeforeSave(): void
    {
        if (!$this->allowAdvancedSlackTwig && $this->isEnabled() && '' !== $this->message) {
            FormTemplateTwig::validate($this->message);
        }
    }

    public function renderMessage(Form $form): string
    {
        $submission = $form->getSubmission();
        $variables = ['form' => $form, 'submission' => $submission];
        if ($this->allowAdvancedSlackTwig && !BasicTwig::isBasic($this->message)) {
            return \Craft::$app->view->renderString($this->message, $variables);
        }

        $fields = [];
        foreach (($submission?->getFieldCollection() ?? $form->getLayout()->getFields())->getStorableFields() as $field) {
            $fields[$field->getHandle()] = $field;
        }
        $variables = FormTemplateTwig::prepareContext($variables);
        $variables['fields'] = $fields;
        if ($submission) {
            $variables['submission'] += $fields;
        }

        return FormTemplateTwig::render($this->message, $variables);
    }

    public function trigger(Form $form): void
    {
        $message = $this->renderMessage($form);
        if (!$message) {
            Freeform::getInstance()
                ->logger
                ->getLogger(FreeformLogger::WEBHOOKS_INTEGRATION)
                ->warning('Slack integration has no message set')
            ;

            return;
        }

        $client = \Craft::createGuzzleClient();
        $client->post($this->getUrl(), ['json' => ['text' => $message]]);

        $this->logger->info('Slack webhook triggered', ['form' => $form->getHandle(), 'submission' => $submission->id]);
        $this->logger->debug('With Payload', ['text' => $message]);
    }
}
