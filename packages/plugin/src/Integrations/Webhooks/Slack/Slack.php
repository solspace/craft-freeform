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
use Solspace\Freeform\Library\Helpers\GuzzleHelper;
use Solspace\Freeform\Library\Integrations\Types\Webhooks\WebhookIntegration;
use Solspace\Freeform\Library\Logging\FreeformLogger;
use Solspace\Freeform\Library\Templates\BasicTwig;
use Solspace\Freeform\Library\Templates\FormTemplateTwig;
use Twig\Error\Error as TwigError;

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
    public const ADVANCED_TWIG = 'allowAdvancedSlackTwig';

    #[Flag(self::FLAG_GLOBAL_PROPERTY)]
    #[Flag(Flag::ADMIN_SENSITIVE)]
    #[Boolean(
        label: 'Allow advanced Craft Twig',
        instructions: 'Lets trusted Slack messages use Craft functions and queries. Review form-specific messages before turning this off.',
        order: 1,
    )]
    protected bool $allowAdvancedSlackTwig = false;

    #[VisibilityFilter('Boolean(enabled)')]
    #[Required]
    #[Flag('twig-diagnostics:sandbox')]
    #[TextArea(
        label: 'Message',
        instructions: 'The message to send to Slack. You can use Twig syntax to render dynamic content.',
        placeholder: 'A new submission has been received for {{ form.name }}',
        rows: 10,
        order: 2,
    )]
    protected string $message = '';

    public function setAdvancedTwigEnabled(bool $enabled): void
    {
        $this->allowAdvancedSlackTwig = $enabled;
    }

    public static function prepareMessage(mixed $candidate, ?string $saved, bool $approved, bool $canEditAdvanced): string
    {
        if (!\is_string($candidate)) {
            throw new \DomainException(Freeform::t('Enter the Slack message as text.'));
        }

        $source = BasicTwig::editorSource($candidate);
        $previous = BasicTwig::editorSource($saved ?? '');
        if (str_replace(["\r\n", "\r"], "\n", $source) === str_replace(["\r\n", "\r"], "\n", $previous)) {
            return $saved ?? $source;
        }

        if ($approved && $canEditAdvanced) {
            return $source;
        }
        if ($approved && !BasicTwig::isBasic($saved) && preg_match('/\{[{%#]/', $previous)) {
            throw new \DomainException(Freeform::t('Only authorized editors can edit this advanced Twig source.'));
        }

        try {
            FormTemplateTwig::validate($source);
        } catch (TwigError $exception) {
            throw new \DomainException($exception->getMessage(), previous: $exception);
        }

        return '' === $source ? '' : BasicTwig::mark($source);
    }

    public function onBeforeSave(): void
    {
        if ($this->isEnabled() && (!$this->allowAdvancedSlackTwig || BasicTwig::isBasic($this->message))) {
            FormTemplateTwig::validate($this->message);
        }
    }

    public function renderMessage(Form $form): string
    {
        $submission = $form->getSubmission();
        $variables = ['form' => $form, 'submission' => $submission];
        if ($this->allowAdvancedSlackTwig && !BasicTwig::isBasic($this->message)) {
            return renderString($this->message, $variables);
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
        $submission = $form->getSubmission();
        $message = $this->renderMessage($form);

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
