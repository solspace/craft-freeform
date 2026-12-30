<?php

namespace Solspace\Freeform\Fields\Implementations\Pro;

use craft\helpers\Html;
use craft\helpers\UrlHelper;
use Solspace\Freeform\Attributes\Field\Type;
use Solspace\Freeform\Attributes\Property\DefaultValue;
use Solspace\Freeform\Attributes\Property\Flag;
use Solspace\Freeform\Attributes\Property\Input;
use Solspace\Freeform\Attributes\Property\Limitation;
use Solspace\Freeform\Attributes\Property\Translatable;
use Solspace\Freeform\Attributes\Property\VisibilityFilter;
use Solspace\Freeform\Fields\Implementations\FileUploadField;
use Solspace\Freeform\Fields\Interfaces\ExtraFieldInterface;
use Solspace\Freeform\Fields\Interfaces\PlaceholderInterface;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Attributes\Attributes;
use Solspace\Freeform\Library\Templates\FormTwigScope;

#[Type(
    name: 'File Drag & Drop',
    typeShorthand: 'file-dnd',
    iconPath: __DIR__.'/../Icons/file-upload-drag-drop.svg',
    previewTemplatePath: __DIR__.'/../PreviewTemplates/file-drag-n-drop.ejs',
)]
class FileDragAndDropField extends FileUploadField implements ExtraFieldInterface, PlaceholderInterface
{
    public const DEFAULT_ACCENT = '#3a85ee';
    public const DEFAULT_THEME = 'light';
    public const DEFAULT_PLACEHOLDER = 'Upload a file or drag and drop';
    private const DEFAULT_CONFIRM_MESSAGE = 'Are you sure?';

    #[Limitation('props.file', 'accentColor')]
    #[DefaultValue('props.file.accentColor')]
    #[Input\ColorPicker(
        label: 'Accent Color',
        instructions: 'Select accent color',
        order: 7,
    )]
    protected string $accent = self::DEFAULT_ACCENT;

    #[Limitation('props.file', 'theme')]
    #[DefaultValue('props.file.theme')]
    #[Input\Select(
        label: 'Theme',
        instructions: 'Select theme',
        order: 8,
        options: [
            'light' => 'Light',
            'dark' => 'Dark',
        ],
    )]
    protected string $theme = self::DEFAULT_THEME;

    #[Translatable]
    #[Limitation('props.file', 'placeholder')]
    #[DefaultValue('props.file.placeholder')]
    #[Flag(FormTwigScope::FIELD_ATTRIBUTE_DIAGNOSTIC)]
    #[Input\Text(
        instructions: 'The placeholder text with instructions for this field.',
        order: 9,
    )]
    protected string $placeholder = self::DEFAULT_PLACEHOLDER;

    #[Limitation('props.file', 'removeFileMessage')]
    #[DefaultValue('props.file.removeFileMessage')]
    #[Input\Text(
        label: 'Remove File Confirmation Message',
        instructions: 'Enter a custom message that will be shown when removing a file from the upload field.',
        order: 70,
        placeholder: 'Are you sure?',
    )]
    protected string $removeFileMessage = '';

    #[Limitation('props.file', 'dialogElement')]
    #[DefaultValue('props.file.dialogElement')]
    #[Input\Boolean(
        label: 'Use Dialog Element',
        instructions: 'If enabled, a dialog element will be used to confirm file removal.',
        order: 80,
    )]
    protected bool $useCustomDialog = false;

    #[VisibilityFilter('Boolean(properties.useCustomDialog)')]
    #[Limitation('props.file', 'dialogSelector')]
    #[DefaultValue('props.file.dialogSelector')]
    #[Input\Text(
        label: 'Custom Confirm Dialog Selector',
        instructions: 'To use a custom dialog element, specify its CSS selector here. If left blank, Freeform will generate its own dialog element.',
        order: 90,
        placeholder: '#my-confirm-dialog',
    )]
    protected string $confirmDialogSelector = '';

    public function getAccent(): string
    {
        return $this->accent;
    }

    public function getTheme(): string
    {
        return $this->theme;
    }

    public function getPlaceholder(): string
    {
        return $this->placeholder;
    }

    public function isUseCustomDialog(): bool
    {
        return $this->useCustomDialog;
    }

    public function getRemoveFileMessage(): string
    {
        return $this->removeFileMessage ?: self::DEFAULT_CONFIRM_MESSAGE;
    }

    public function getConfirmDialogSelector(): string
    {
        return $this->confirmDialogSelector;
    }

    public function getType(): string
    {
        return self::TYPE_FILE_DRAG_AND_DROP;
    }

    public function getInputHtml(): string
    {
        if (false === $this->getParameters()->useCustomAttributes && $this->getParentField() instanceof RepeaterField) {
            return parent::getInputHtml();
        }

        $messageFiles = Freeform::t(
            'Maximum file upload limit of {limit} reached',
            ['limit' => $this->getFileCount()]
        );
        $messageSize = Freeform::t(
            'Maximum file upload size is {maxFileSize}KB',
            ['maxFileSize' => $this->getMaxFileSizeKB()]
        );

        $fileCount = 0;
        if (is_countable($this->getValue())) {
            $fileCount = \count($this->getValue());
        }

        $placeholderText = $this->translate('placeholder', $this->getPlaceholder());
        $ariaDescribedBy = $this->getHandle().'-messages';

        $attributes = $this->getAttributes()
            ->getInput()
            ->clone()
            ->setIfEmpty('type', 'button')
            ->setIfEmpty('aria-label', $placeholderText)
            ->setIfEmpty('aria-describedby', $ariaDescribedBy)
            ->append('class', 'freeform-file-dnd__input')
            ->replace('data-freeform-file-upload', $this->getHandle())
            ->replace('data-file-count', $fileCount)
            ->replace('data-max-files', $this->getFileCount())
            ->replace('data-max-size', $this->getMaxFileSizeBytes())
            ->setIfEmpty('data-theme', $this->getTheme())
            ->setIfEmpty('data-message-progress', Freeform::t('Upload in progress...'))
            ->setIfEmpty('data-message-complete', Freeform::t('Upload complete!'))
            ->setIfEmpty('data-message-files', $messageFiles)
            ->setIfEmpty('data-message-size', $messageSize)
            ->setIfEmpty('data-accent', $this->getAccent())
            ->setIfEmpty('data-base-url', UrlHelper::siteUrl('/freeform'))
            ->set('data-confirm-message', $this->getRemoveFileMessage())
        ;

        if ($this->isShowUploadRequirements()) {
            $attributes->append('aria-describedby', $this->getIdAttribute().'-upload-requirements');
        }

        if ($this->isUseCustomDialog()) {
            $attributes->set('data-dialog-selector', $this->getConfirmDialogSelector());
        }

        $sample = $this->getSampleFileDescriptor();
        if ($sample) {
            $attributes->set('data-freeform-sample-file', json_encode($sample, \JSON_THROW_ON_ERROR));
        }

        $output = '<div data-placeholder class="freeform-file-dnd__placeholder">';
        $output .= $placeholderText;
        $output .= '</div>';
        $output .= '<div data-preview-zone class="freeform-file-dnd__preview-zone"></div>';

        $messageAttributes = (new Attributes())
            ->set('id', $ariaDescribedBy)
            ->set('aria-live', 'polite')
            ->set('data-messages')
            ->append('class', 'freeform-file-dnd__messages')
        ;

        $output .= Html::tag('ul', '', $messageAttributes->toHtmlTagArray());
        $output .= Html::tag(
            'input',
            '',
            ['type' => 'file', 'id' => 'form-input-'.$this->getHandle(), 'multiple' => true]
        );

        $errorTag = '<div data-error-append-target="'.$this->getHandle().'"></div>';
        $tag = Html::tag(
            $attributes->getTag('button'),
            $output,
            $attributes->toHtmlTagArray(['field' => $this])
        );

        $requirements = $this->parameters->uploadRequirementsInInput === false ? '' : $this->getUploadRequirementsHtml();

        return $tag.$requirements.$errorTag;
    }

    public function uploadFile(): ?array
    {
        return null;
    }

    public function includeInGqlSchema(): bool
    {
        return false;
    }
}
