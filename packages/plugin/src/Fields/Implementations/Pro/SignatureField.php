<?php

namespace Solspace\Freeform\Fields\Implementations\Pro;

use CraftCms\Cms\Support\Html;
use GraphQL\Type\Definition\Type as GQLType;
use Solspace\Freeform\Attributes\Field\Type;
use Solspace\Freeform\Attributes\Property\DefaultValue;
use Solspace\Freeform\Attributes\Property\Input;
use Solspace\Freeform\Attributes\Property\Limitation;
use Solspace\Freeform\Attributes\Property\Translatable;
use Solspace\Freeform\Attributes\Property\VisibilityFilter;
use Solspace\Freeform\Fields\AbstractField;
use Solspace\Freeform\Fields\Interfaces\EncryptionInterface;
use Solspace\Freeform\Fields\Interfaces\ExtraFieldInterface;
use Solspace\Freeform\Fields\Interfaces\GroupedFieldInterface;
use Solspace\Freeform\Fields\Interfaces\NoEmailPresenceInterface;
use Solspace\Freeform\Fields\Interfaces\SkipGibberishCheckInterface;
use Solspace\Freeform\Fields\Traits\EncryptionTrait;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Attributes\Attributes;
use Solspace\Freeform\Library\Helpers\SignatureHelper;
use Twig\Markup;

#[Type(
    name: 'Signature',
    typeShorthand: 'signature',
    iconPath: __DIR__.'/../Icons/signature.svg',
    previewTemplatePath: __DIR__.'/../PreviewTemplates/signature.ejs',
)]
class SignatureField extends AbstractField implements GroupedFieldInterface, ExtraFieldInterface, EncryptionInterface, NoEmailPresenceInterface, SkipGibberishCheckInterface
{
    use EncryptionTrait;

    #[Limitation('props.signature', 'width')]
    #[DefaultValue('props.signature.width')]
    #[Translatable]
    #[Input\Integer(
        label: 'Width of Pad',
        unit: 'px',
    )]
    protected int $width = 400;

    #[Limitation('props.signature', 'height')]
    #[DefaultValue('props.signature.height')]
    #[Translatable]
    #[Input\Integer(
        label: 'Height of Pad',
        unit: 'px',
    )]
    protected int $height = 100;

    #[Limitation('props.signature', 'allowTyped')]
    #[DefaultValue('props.signature.allowTyped')]
    #[Input\Boolean(
        label: 'Allow Typed Signatures',
        instructions: 'Let visitors type their signature instead of drawing it.',
        value: false,
    )]
    protected bool $allowTypedSignature = false;

    #[Input\Boolean(
        label: 'Customize Appearance',
        instructions: 'Use custom signature colors and cursor settings instead of the formatting template defaults.',
        value: false,
    )]
    // Existing records without this setting keep their original appearance.
    // The field catalog explicitly supplies false for newly created fields.
    protected bool $customizeAppearance = true;

    #[VisibilityFilter('properties.customizeAppearance')]
    #[Input\Boolean(label: 'Show Pen Cursor', value: true)]
    protected bool $showPenCursor = true;

    #[VisibilityFilter('properties.customizeAppearance')]
    #[Limitation('props.signature', 'borderColor')]
    #[DefaultValue('props.signature.borderColor')]
    #[Translatable]
    #[Input\ColorPicker(
        label: 'Border color of Pad',
    )]
    protected string $borderColor = '#999999';

    #[VisibilityFilter('properties.customizeAppearance')]
    #[Limitation('props.signature', 'backgroundColor')]
    #[DefaultValue('props.signature.backgroundColor')]
    #[Translatable]
    #[Input\ColorPicker(
        label: 'Background color of Pad',
    )]
    protected string $backgroundColor = 'rgba(0,0,0,0)';

    #[VisibilityFilter('properties.customizeAppearance')]
    #[Limitation('props.signature', 'penColor')]
    #[DefaultValue('props.signature.penColor')]
    #[Translatable]
    #[Input\ColorPicker(
        label: 'Pen color',
    )]
    protected string $penColor = '#000000';

    #[Limitation('props.signature', 'penDotSize')]
    #[DefaultValue('props.signature.penDotSize')]
    #[Translatable]
    #[Input\Integer(
        label: 'Pen dot size',
        instructions: 'The size of the dot when drawing on the pad.',
        step: 0.1,
        unit: 'px',
    )]
    protected float $penDotSize = 2.5;

    /**
     * Return the field TYPE.
     */
    public function getType(): string
    {
        return self::TYPE_SIGNATURE;
    }

    public function getWidth(): int
    {
        return $this->getTranslationTable()->get('width', $this->width);
    }

    public function getHeight(): int
    {
        return $this->getTranslationTable()->get('height', $this->height);
    }

    public function getBorderColor(): string
    {
        if (!$this->isCustomizeAppearance()) {
            return '#999999';
        }

        return $this->getTranslationTable()->get('borderColor', $this->borderColor);
    }

    public function getBackgroundColor(): string
    {
        if (!$this->isCustomizeAppearance()) {
            // The white writing surface is CSS only; saved ink stays transparent.
            return 'rgba(0,0,0,0)';
        }

        return $this->getTranslationTable()->get('backgroundColor', $this->backgroundColor);
    }

    public function getPenColor(): string
    {
        if (!$this->isCustomizeAppearance()) {
            return '#000000';
        }

        return $this->getTranslationTable()->get('penColor', $this->penColor);
    }

    public function getPenDotSize(): float
    {
        return $this->getTranslationTable()->get('penDotSize', $this->penDotSize);
    }

    public function isAllowTypedSignature(): bool
    {
        return $this->allowTypedSignature;
    }

    public function isCustomizeAppearance(): bool
    {
        return $this->customizeAppearance;
    }

    public function isShowPenCursor(): bool
    {
        return !$this->customizeAppearance || $this->showPenCursor;
    }

    public function getImageDataUrl(): ?string
    {
        $value = $this->getValue();

        return null !== SignatureHelper::decodeImage($value) ? trim($value) : null;
    }

    public function getReadableOutputValue(): Markup|string
    {
        $image = $this->getValue();
        if (preg_match('/^data:image\/(png|jpeg);base64,(?:[A-Za-z0-9+\/]{4})*(?:[A-Za-z0-9+\/]{4}|[A-Za-z0-9+\/]{3}=|[A-Za-z0-9+\/]{2}={2})$/', $image)) {
            return new Markup(
                \sprintf(
                    '<img src="%s" alt="%s" />',
                    $this->getValue(),
                    $this->getLabel(),
                ),
                'UTF-8',
            );
        }

        return $image ?: '';
    }

    public function getContentGqlMutationArgumentType(): array|GQLType
    {
        $description = $this->getContentGqlDescription();
        $description[] = 'Expects the contents of the file in Base64 format.';
        $description = implode("\n", $description);

        return [
            'name' => $this->getContentGqlHandle(),
            'type' => $this->getContentGqlType(),
            'description' => trim($description),
        ];
    }

    /**
     * Assemble the Input HTML string.
     */
    protected function getInputHtml(): string
    {
        $attributes = $this->getAttributes()
            ->getInput()
            ->clone()
            ->set('type', 'button')
            ->remove('id')
            ->set('data-signature-clear')
        ;

        $hasMarginStyle = false;
        foreach ($attributes as $key => $value) {
            if ('style' === strtolower($key) && \is_string($value) && str_contains($value, 'margin')) {
                $hasMarginStyle = true;

                break;
            }
        }

        if (!$hasMarginStyle) {
            $attributes->replace('style', 'margin-top: 10px;');
        }

        $inputAttributes = (new Attributes())
            ->clone()
            ->remove('id')
            ->set('type', 'hidden')
            ->set('aria-describedby', $this->getAttributes()->getInput()->get('aria-describedby', false))
            ->set('aria-invalid', $this->getAttributes()->getInput()->get('aria-invalid', false))
            ->set('disabled', $this->getAttributes()->getInput()->get('disabled', false))
            ->set('name', $this->getHandle())
            ->set('value', $this->getValue())
            ->set($this->getRequiredAttribute())
        ;

        $output = '<div class="freeform-signature-wrapper" style="position: relative;">';
        $output .= Html::tag(
            $inputAttributes->getTag('input'),
            '',
            $inputAttributes->toHtmlTagArray([
                'field' => $this,
            ])
        );

        $canvasAttributes = (new Attributes())
            ->set('style', 'padding: 1px; display: block; border-radius: 5px;')
            ->set('width', $this->getWidth())
            ->set('height', $this->getHeight())
            ->set('id', $this->getIdAttribute())
            ->set('data-pen-color', $this->getPenColor())
            ->set('data-dot-size', $this->getPenDotSize())
            ->set('data-border-color', $this->getBorderColor())
            ->set('data-background-color', $this->getBackgroundColor())
            ->set('aria-hidden', 'true')
            ->set('data-signature-field')
            ->set('data-signature-customize-appearance', $this->isCustomizeAppearance() ? 'true' : 'false')
            ->set('data-signature-pen-cursor', $this->isShowPenCursor() ? 'true' : 'false')
        ;

        $output .= Html::tag(
            'canvas',
            'Your browser does not support the Signature field',
            $canvasAttributes->toHtmlTagArray()
        );

        if ($this->isAllowTypedSignature()) {
            $typedId = $this->getIdAttribute().'-typed';
            $typedAttributes = $this->getAttributes()->getTypedInput()->clone()
                ->set('type', 'text')->set('id', $typedId)->set('data-signature-typed')
                ->set('autocomplete', 'off')->set('maxlength', 200)
                ->set('aria-describedby', $this->getAttributes()->getInput()->get('aria-describedby', false))
                ->set('aria-invalid', $this->getAttributes()->getInput()->get('aria-invalid', false))
                ->set('disabled', $this->getAttributes()->getInput()->get('disabled', false))
            ;
            $labelAttributes = $this->getAttributes()->getTypedLabel()->clone()->set('for', $typedId);
            $containerAttributes = $this->getAttributes()->getTypedContainer()->clone()->append('class', 'freeform-signature-type');
            $output .= '<div'.$containerAttributes.'>';
            $output .= Html::tag('input', '', $typedAttributes->toHtmlTagArray());
            $output .= Html::tag('label', Html::encode(Freeform::t('Or type your signature')), $labelAttributes->toHtmlTagArray());
            $output .= '</div>';
        }
        $output .= Html::tag('button', Freeform::t('Clear'), $attributes->toHtmlTagArray(['field' => $this]));

        $output .= '</div>';

        return $output;
    }
}
