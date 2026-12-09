<?php

namespace Solspace\Freeform\Attributes\Integration;

use Solspace\Freeform\Attributes\Property\PropertyCollection;
use Solspace\Freeform\Library\Helpers\ResourceUrlHelper;
use Solspace\Freeform\Library\Integrations\SingletonIntegrationInterface;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\Ignore;

#[\Attribute(\Attribute::TARGET_CLASS)]
class Type implements \Stringable
{
    public const TYPE_CAPTCHAS = 'captchas';
    public const TYPE_CRM = 'crm';
    public const TYPE_EMAIL_MARKETING = 'email-marketing';
    public const TYPE_ELEMENTS = 'elements';
    public const TYPE_PAYMENT_GATEWAYS = 'payment-gateways';
    public const TYPE_WEBHOOKS = 'webhooks';
    public const TYPE_SINGLE = 'single';
    public const TYPE_SPAM_BLOCK = 'spam-blocking';
    public const TYPE_AI = 'ai';
    public const TYPE_OTHER = 'other';
    public const GROUP_TRACKING_MONITORING = 'tracking-monitoring';

    public array $editions = [];
    public string $class;
    public string $shortName;
    public ?PropertyCollection $properties;

    public function __construct(
        public string $name,
        public string $type,
        public ?string $version = null,
        #[Ignore]
        public ?string $readme = null,
        #[Ignore]
        public ?string $iconPath = null,
        public ?string $navigationGroup = null,
        public ?string $settingsWarning = null,
        public ?string $settingsWarningReplacement = null,
        public ?string $settingsWarningInstructions = null,
    ) {}

    public function __toString(): string
    {
        return $this->name;
    }

    public function getNameWithVersion(): string
    {
        return trim($this->name.' '.$this->version);
    }

    public function getReadmeContent(): ?string
    {
        if ($this->readme && file_exists($this->readme)) {
            return file_get_contents($this->readme);
        }

        return null;
    }

    public function editionCheck(string $edition): bool
    {
        if (empty($this->editions)) {
            return true;
        }

        return \in_array($edition, $this->editions, true);
    }

    public function implements(string $interface): bool
    {
        return (new \ReflectionClass($this->class))->implementsInterface($interface);
    }

    public function isSingleton(): bool
    {
        return $this->implements(SingletonIntegrationInterface::class);
    }

    #[Ignore]
    public function getIconUrl(): ?string
    {
        if ($this->iconPath && file_exists($this->iconPath)) {
            return ResourceUrlHelper::publishedUrl($this->iconPath, true);
        }

        return null;
    }

    #[Groups(['integration-edit'])]
    public function getIconSvg(): ?string
    {
        if ($this->iconPath && file_exists($this->iconPath)) {
            if (str_ends_with($this->iconPath, '.svg')) {
                return file_get_contents($this->iconPath);
            }

            return null;
        }

        return null;
    }
}
