<?php

namespace Solspace\Freeform\Library\Templates;

use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Helpers\IsolatedTwig;
use Solspace\Freeform\Library\Helpers\JsonHelper;
use Twig\Error\Error as TwigError;

enum FormTwigScope: int
{
    case HtmlBlocks = 1;
    case ManualRecipients = 2;
    case FieldAttributes = 4;
    case IntegrationMappings = 8;

    public const METADATA = 'legacyTwigScopes';

    public function setting(): string
    {
        // phpcs:ignore PHPCompatibility.Variables.ForbiddenThisUseContexts.OutsideObjectContext -- PHPCompatibility 9 does not recognize enum instance methods.
        return match ($this) {
            self::HtmlBlocks => 'allowLegacyHtmlBlockTwig',
            self::ManualRecipients => 'allowLegacyManualRecipientTwig',
            self::FieldAttributes => 'allowLegacyFieldAttributeTwig',
            self::IntegrationMappings => 'allowLegacyIntegrationMappingTwig',
        };
    }

    public static function fromMetadata(mixed $metadata): int
    {
        return (int) (JsonHelper::decode($metadata)->{self::METADATA} ?? 0);
    }

    public function enabled(int $scopes): bool
    {
        // phpcs:ignore PHPCompatibility.Variables.ForbiddenThisUseContexts.OutsideObjectContext -- PHPCompatibility 9 does not recognize enum instance methods.
        return (bool) ($scopes & $this->value);
    }

    public function render(Form $form, string $source, array $context, ?IsolatedTwig $legacy = null): string
    {
        // phpcs:ignore PHPCompatibility.Variables.ForbiddenThisUseContexts.OutsideObjectContext -- PHPCompatibility 9 does not recognize enum instance methods.
        return $form->allowsLegacyTwig($this) && !BasicTwig::isBasic($source)
            ? ($legacy ?? new IsolatedTwig())->render($source, $context)
            : FormTemplateTwig::render($source, $context);
    }

    public static function prepare(mixed $saved, mixed $posted, bool $advanced, bool $canEdit): mixed
    {
        if (!\is_string($posted)) {
            return $posted;
        }

        $source = BasicTwig::editorSource($posted);
        if (\is_string($saved) && self::normalize($source) === self::normalize(BasicTwig::editorSource($saved))) {
            return $saved;
        }
        if ($advanced && $canEdit && !BasicTwig::isBasic($posted)) {
            return $source;
        }
        if ($advanced && !$canEdit && \is_string($saved) && !BasicTwig::isBasic($saved) && self::hasTwig($saved)) {
            throw new \DomainException('Ask an administrator for access to edit this advanced Twig.');
        }
        if (!self::hasTwig($source)) {
            return $source;
        }

        try {
            FormTemplateTwig::validate($source);
        } catch (TwigError $exception) {
            throw new \DomainException('Use standard Freeform Twig in this field, or ask an administrator to enable advanced Twig.', previous: $exception);
        }

        return BasicTwig::mark($source);
    }

    public static function hasTwig(string $source): bool
    {
        return 1 === preg_match('/\{[{%#]/', $source);
    }

    private static function normalize(string $source): string
    {
        return str_replace(["\r\n", "\r"], "\n", $source);
    }
}
