<?php

namespace Solspace\Freeform\Integrations\Single\PostForwarding;

use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Attributes\Property\Edition;
use Solspace\Freeform\Attributes\Property\Flag;
use Solspace\Freeform\Attributes\Property\Input;
use Solspace\Freeform\Attributes\Property\Input\Text;
use Solspace\Freeform\Attributes\Property\Input\TextArea;
use Solspace\Freeform\Attributes\Property\VisibilityFilter;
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

    public const EVENT_POST_FORWARDING = 'post-forwarding';
    public const ADVANCED_DESTINATIONS = 'allowAdvancedPostForwardingDestinations';

    #[VisibilityFilter('enabled')]
    #[Flag(self::FLAG_ENV_SUGGEST)]
    #[Flag('twig-diagnostics:post-forwarding')]
    #[Text(
        label: 'URL',
        instructions: 'Enter the URL that should receive the submission. Use `form` and `submission` Twig variables in the path or query string.',
        placeholder: 'https://example.com',
    )]
    protected string $url = '';

    #[VisibilityFilter('enabled || values.allowAdvancedPostForwardingDestinations === true')]
    #[Flag(self::FLAG_INSTANCE_ONLY)]
    #[Flag(Flag::ADMIN_SENSITIVE)]
    #[Input\Boolean(
        label: 'Allow advanced forwarding destinations',
        instructions: 'Allows private destinations and URLs whose host is set by Twig. Enable only for trusted forwarding setups. Standard Twig variables in the path and query string work with either setting.',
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

    public function getErrorTrigger(): string
    {
        return $this->getProcessedValue($this->errorTrigger);
    }

    public function allowsAdvancedDestinations(): bool
    {
        return $this->allowAdvancedPostForwardingDestinations;
    }

    public function isSendFiles(): bool
    {
        return $this->getProcessedBoolean($this->sendFiles);
    }
}
