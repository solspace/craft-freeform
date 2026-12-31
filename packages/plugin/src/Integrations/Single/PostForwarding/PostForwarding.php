<?php

namespace Solspace\Freeform\Integrations\Single\PostForwarding;

use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Attributes\Property\Edition;
use Solspace\Freeform\Attributes\Property\Flag;
use Solspace\Freeform\Attributes\Property\Input;
use Solspace\Freeform\Attributes\Property\Input\Text;
use Solspace\Freeform\Attributes\Property\Input\TextArea;
use Solspace\Freeform\Attributes\Property\VisibilityFilter;
use Solspace\Freeform\Events\PostForwarding\PostForwardingEvent;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Integrations\BaseIntegration;
use Solspace\Freeform\Library\Integrations\EnabledByDefault\EnabledByDefaultTrait;
use Solspace\Freeform\Library\Integrations\SingletonIntegrationInterface;

#[Edition(Edition::PRO)]
#[Type(
    name: 'Post Forwarding',
    type: Type::TYPE_SINGLE,
    navigationGroup: Type::TYPE_WEBHOOKS,
    readme: __DIR__.'/README.md',
    iconPath: __DIR__.'/icon.svg',
)]
class PostForwarding extends BaseIntegration implements SingletonIntegrationInterface
{
    use EnabledByDefaultTrait;

    /**
     * @deprecated 6.0.0 Listen for {@see PostForwardingEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_POST_FORWARDING = 'post-forwarding';
    public const ADVANCED_DESTINATIONS = 'allowAdvancedPostForwardingDestinations';

    #[VisibilityFilter('enabled')]
    #[Flag('twig-diagnostics:forwarding')]
    #[Flag(self::FLAG_ENV_SUGGEST)]
    #[Text(
        label: 'URL',
        instructions: 'Enter the URL that receives the submission. Twig variables can be used in the path or query string. Administrators can approve advanced destinations for individual forms.',
        placeholder: 'https://example.com',
    )]
    protected string $url = '';

    #[Flag(self::FLAG_INSTANCE_ONLY)]
    #[Flag(Flag::ADMIN_SENSITIVE)]
    #[Input\Boolean(
        label: 'Allow advanced forwarding destinations',
        instructions: 'Allows private destinations and URLs whose host is set by Twig for this form. Use this only for a trusted forwarding destination.',
    )]
    protected bool $allowAdvancedPostForwardingDestinations = false;

    #[VisibilityFilter('enabled')]
    #[TextArea(
        label: 'Error Trigger',
        instructions: "Provide a keyword or phrase Freeform should check for in the output of the external POST URL to know if and when there's an error to log, e.g. 'error' or 'an error occurred'. You can use Twig variables for `form` and `submission` to process the Error Trigger.",
    )]
    protected string $errorTrigger = '';

    #[VisibilityFilter('enabled')]
    #[Input\BooleanEnv(
        label: 'Include Uploaded Files',
        instructions: 'If files are present in the form submission, they will be attached to the payload and sent as multipart form data.',
    )]
    protected string $sendFiles = 'false';

    public function getUrl(): string
    {
        return $this->getProcessedValue($this->url);
    }

    public function setAdvancedDestinationsAllowed(bool $approved): void
    {
        $this->allowAdvancedPostForwardingDestinations = $approved;
    }

    public function allowsAdvancedDestinations(): bool
    {
        return $this->allowAdvancedPostForwardingDestinations;
    }

    public function getErrorTrigger(): string
    {
        return $this->getProcessedValue($this->errorTrigger);
    }

    public function isSendFiles(): bool
    {
        return $this->getProcessedBoolean($this->sendFiles);
    }
}
