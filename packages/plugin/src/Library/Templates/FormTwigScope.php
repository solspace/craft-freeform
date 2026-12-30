<?php

namespace Solspace\Freeform\Library\Templates;

use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Helpers\IsolatedTwig;
use Solspace\Freeform\Records\FormRecord;
use yii\db\Expression;

// phpcs:disable PHPCompatibility.Variables.ForbiddenThisUseContexts.OutsideObjectContext -- This PHPCompatibility version does not recognize enum methods.
enum FormTwigScope: int
{
    case HtmlBlocks = 1;
    case ManualRecipients = 2;
    case FieldAttributes = 4;
    case IntegrationMappings = 8;

    public const COLUMN = 'legacyTwigScopes';
    public const EXISTING_SCOPES = 15;
    public const FIELD_ATTRIBUTE_DIAGNOSTIC = 'twig-diagnostics:field-attribute';

    public function setting(): string
    {
        return match ($this) {
            self::HtmlBlocks => 'allowLegacyHtmlBlockTwig',
            self::ManualRecipients => 'allowLegacyManualRecipientTwig',
            self::FieldAttributes => 'allowLegacyFieldAttributeTwig',
            self::IntegrationMappings => 'allowLegacyIntegrationMappingTwig',
        };
    }

    public function category(): string
    {
        return match ($this) {
            self::HtmlBlocks => 'html-block-twig',
            self::ManualRecipients => 'manual-recipient-twig',
            self::FieldAttributes => 'field-attribute-twig',
            self::IntegrationMappings => 'integration-mapping-twig',
        };
    }

    public function isEnabled(int $scopes): bool
    {
        return 0 !== ($scopes & $this->value);
    }

    public function withPreference(int $scopes, bool $enabled): int
    {
        return $enabled ? $scopes | $this->value : $scopes & ~$this->value;
    }

    public function anyEnabled(): bool
    {
        return FormRecord::find()->where(new Expression('([[legacyTwigScopes]] & :scope) <> 0', [':scope' => $this->value]))->exists();
    }

    public function render(Form $form, IsolatedTwig $legacy, string $source, array $context): string
    {
        if (BasicTwig::isBasic($source) && $this === self::ManualRecipients && ($context['allFields'] ?? null) instanceof \Traversable) {
            $context['allFields'] = iterator_to_array($context['allFields']);
        }

        return $form->allowsLegacyTwig($this) && !BasicTwig::isBasic($source)
            ? $legacy->render($source, $context)
            : FormTemplateTwig::render($source, $context);
    }
}
