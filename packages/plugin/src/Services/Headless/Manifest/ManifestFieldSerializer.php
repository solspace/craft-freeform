<?php

namespace Solspace\Freeform\Services\Headless\Manifest;

use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Fields\Implementations\CheckboxField;
use Solspace\Freeform\Fields\Implementations\ContentField;
use Solspace\Freeform\Fields\Implementations\DropdownField;
use Solspace\Freeform\Fields\Implementations\EmailField;
use Solspace\Freeform\Fields\Implementations\FileUploadField;
use Solspace\Freeform\Fields\Implementations\HtmlField;
use Solspace\Freeform\Fields\Implementations\MultipleSelectField;
use Solspace\Freeform\Fields\Implementations\NumberField;
use Solspace\Freeform\Fields\Implementations\Pro\CalculationField;
use Solspace\Freeform\Fields\Implementations\Pro\CardsField;
use Solspace\Freeform\Fields\Implementations\Pro\ConfirmationField;
use Solspace\Freeform\Fields\Implementations\Pro\DatetimeField;
use Solspace\Freeform\Fields\Implementations\Pro\FileDragAndDropField;
use Solspace\Freeform\Fields\Implementations\Pro\GroupField;
use Solspace\Freeform\Fields\Implementations\Pro\ImageField;
use Solspace\Freeform\Fields\Implementations\Pro\LayoutField;
use Solspace\Freeform\Fields\Implementations\Pro\LocationField;
use Solspace\Freeform\Fields\Implementations\Pro\OpinionScaleField;
use Solspace\Freeform\Fields\Implementations\Pro\PasswordField;
use Solspace\Freeform\Fields\Implementations\Pro\PhoneField;
use Solspace\Freeform\Fields\Implementations\Pro\RangeField;
use Solspace\Freeform\Fields\Implementations\Pro\RatingField;
use Solspace\Freeform\Fields\Implementations\Pro\RegexField;
use Solspace\Freeform\Fields\Implementations\Pro\RepeaterField;
use Solspace\Freeform\Fields\Implementations\Pro\RichTextField;
use Solspace\Freeform\Fields\Implementations\Pro\SignatureField;
use Solspace\Freeform\Fields\Implementations\Pro\SummaryField;
use Solspace\Freeform\Fields\Implementations\Pro\TableField;
use Solspace\Freeform\Fields\Implementations\TextareaField;
use Solspace\Freeform\Fields\Implementations\TextField;
use Solspace\Freeform\Fields\Interfaces\OptionsInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Integrations\PaymentGateways\Mollie\Fields\MollieField;
use Solspace\Freeform\Integrations\PaymentGateways\PayPal\Fields\PayPalField;
use Solspace\Freeform\Integrations\PaymentGateways\Square\Fields\SquareField;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Fields\StripeField;
use Solspace\Freeform\Library\Helpers\HashHelper;
use Solspace\Freeform\Services\FilesService;

class ManifestFieldSerializer
{
    public function __construct(
        private ManifestLayoutSerializer $layoutSerializer,
        private ManifestExtensionResolver $extensionResolver,
        private FilesService $filesService,
    ) {}

    /**
     * @param array<string, FieldInterface> $fieldsByHandle
     *
     * @return array<string, array<string, mixed>>
     */
    public function serialize(Form $form, array $fieldsByHandle): array
    {
        $serialized = [];
        foreach ($fieldsByHandle as $handle => $field) {
            $serialized[$handle] = $this->serializeField($form, $field);
        }

        return $serialized;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeField(Form $form, FieldInterface $field): array
    {
        $type = $field->getType();
        $renderer = $this->extensionResolver->resolveRenderer($type);

        $data = [
            'id' => $field->getId(),
            'uid' => $field->getUid(),
            'handle' => $field->getHandle(),
            'type' => $type,
            'label' => $field->getLabel(),
            'instructions' => $field->getInstructions(),
            'required' => $field->isRequired(),
            'requiredMessage' => null,
            'defaultValue' => $this->resolveDefaultValue($field),
            'placeholder' => method_exists($field, 'getPlaceholder') ? $field->getPlaceholder() : null,
            'attributes' => [
                'container' => (object) [],
                'label' => (object) [],
                'input' => (object) [],
            ],
            'validation' => $this->serializeValidation($field),
            'frontend' => [
                'renderer' => $renderer,
                'extension' => $this->extensionResolver->resolveExtension($type),
                'config' => $this->serializeFrontendConfig($form, $field),
            ],
        ];

        if (method_exists($field, 'getBrowserAutofill')) {
            // Match standard rendering: a custom input attribute takes precedence.
            $custom = $field->getAttributes()->getInput()->get('autocomplete');
            $autofill = $custom ?? $field->getBrowserAutofill();
            if (\is_string($autofill) && '' !== $autofill) {
                $data['attributes']['input'] = ['autocomplete' => $autofill];
            }
        }

        if ($field instanceof OptionsInterface) {
            $data['options'] = $this->serializeOptions($field);
        }

        if ($field instanceof GroupField) {
            $data['layout'] = [
                'rows' => $this->layoutSerializer->serializeGroupLayout($field->getLayout()),
            ];
            if ($field instanceof LayoutField) {
                $data['layout']['columns'] = $field->getColumnWidths();
                $data['layout']['gap'] = $field->getGap();
                $data['layout']['stack'] = $field->isStackedOnMobile();
                $data['layout']['verticalAlignment'] = $field->getVerticalAlignment();
                $data['layout']['appearance'] = $field->getAppearanceStyle();
                $data['layout']['cardStyle'] = $field->getCardStyle();
            }
        }

        if ($field instanceof ContentField) {
            $data['content'] = ['rendered' => ['html' => (string) $field->renderInput()]];
        }

        if ($field instanceof RepeaterField) {
            $children = [];
            $rows = [];
            foreach ($field->getLayout()?->getRows() ?? [] as $row) {
                $uids = [];
                foreach ($row->getFields() as $child) {
                    $uid = $child->getUid();
                    if (!$uid || !$field->supportsDefinition($child)) {
                        continue;
                    }

                    $uids[] = $uid;
                    $children[$uid] = $this->serializeField($form, $child);
                }
                if ($uids) {
                    $rows[] = ['uid' => $row->getUid(), 'fields' => $uids];
                }
            }

            $data['layout'] = ['rows' => $rows, 'fields' => (object) $children];
        }

        if ($field instanceof HtmlField || $field instanceof RichTextField) {
            $content = $field instanceof HtmlField ? $field->getContent() : (string) $field->getValue();
            $data['content'] = [
                'rendered' => [
                    'html' => $content,
                ],
            ];
        }

        if ($field instanceof ImageField) {
            $assetIds = $field->getAssetId();
            $assetId = $assetIds ? reset($assetIds) : null;
            $asset = $assetId ? $field->getAsset((int) $assetId) : null;
            $data['content'] = [
                'image' => [
                    'style' => $field->getDisplayStyles(),
                    'src' => $asset ? $field->getSrc($asset) : null,
                    'srcset' => $asset ? $field->getSrcset($asset) : null,
                    'alt' => $asset ? $asset->title : ($field->getLabel() ?: ''),
                ],
            ];
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeFrontendConfig(Form $form, FieldInterface $field): array
    {
        if ($field instanceof RepeaterField) {
            return [
                'minimum' => $field->getMinimum(),
                'maximum' => $field->getMaximum(),
                'initial' => $field->getInitialCount(),
                'itemLabel' => $field->getItemLabel(),
                'addLabel' => $field->getAddLabel(),
                'removeLabel' => $field->getRemoveLabel(),
            ];
        }
        if ($field instanceof LocationField) {
            return $field->getLocationConfig();
        }
        if ($field instanceof PhoneField && $field->isInternational()) {
            return $field->getInternationalConfig();
        }
        if ($field instanceof CheckboxField) {
            return [
                'checkedByDefault' => $field->isCheckedByDefault(),
                'checkedValue' => $field->getDefaultValue(),
            ];
        }
        if ($field instanceof DropdownField || $field instanceof MultipleSelectField) {
            return ['searchable' => $field->getSearchableConfig()];
        }

        if ($field instanceof RangeField) {
            return ['min' => $field->getMinValue(), 'max' => $field->getMaxValue(), 'step' => $field->getStep()];
        }

        if ($field instanceof NumberField) {
            return $field->getNumberConfig();
        }

        if ($field instanceof SummaryField) {
            return $field->getSummaryConfig();
        }

        if ($field instanceof TextField || $field instanceof TextareaField) {
            $textConfig = [];

            if ($field instanceof TextareaField) {
                $rows = $field->getRows();
                if ($rows) {
                    $textConfig['rows'] = $rows;
                }

                if ($field->isAutoGrow()) {
                    $textConfig['autoGrow'] = true;
                    $maxHeight = $field->getAutoGrowMaxHeight();
                    if (null !== $maxHeight) {
                        $textConfig['autoGrowMaxHeight'] = $maxHeight;
                    }
                }
            }

            if ($field->isShowCharacterCount()) {
                $textConfig['showCharacterCount'] = true;
                $textConfig['characterCountMessages'] = $field->getCharacterCountMessages();
            }

            if ($textConfig) {
                return $textConfig;
            }
        }

        if ($field instanceof PasswordField && $field->isShowPasswordToggle()) {
            return ['showPasswordToggle' => true, 'passwordToggleLabels' => $field->getPasswordToggleLabels()];
        }

        if ($field instanceof EmailField && $field->isSuggestEmailCorrections()) {
            return ['suggestEmailCorrections' => true, 'emailSuggestionLabels' => $field->getEmailSuggestionLabels()];
        }

        if ($field instanceof DatetimeField) {
            return [
                'picker' => $field->getPicker(),
                'pickerMinDate' => $field->getPickerMinDate(),
                'pickerMaxDate' => $field->getPickerMaxDate(),
                'referenceDate' => $field->getPickerReferenceDate(),
                'referenceTimestamp' => $field->getPickerReferenceTimestamp(),
                'minDateOffset' => $field->getMinDateOffset(),
                'maxDateOffset' => $field->getMaxDateOffset(),
                'labels' => $field->getPickerLabels(),
                'minuteStep' => $field->getMinuteStep(),
                'dateTimeType' => $field->getDateTimeType(),
                'useNativeTypes' => $field->isUseNativeTypes(),
                'useDatepicker' => $field->isUseDatepicker(),
                'locale' => $field->getLocale() ?: \Craft::$app->locale->id,
                'format' => $field->getFormat(),
                'datepickerFormat' => $field->getDatepickerFormat(),
                'nativeInputType' => $field->getInputType(),
                'clock24h' => $field->isClock24h(),
                'minDate' => $field->getMinDateInputValue($field->isUseNativeTypes() ? $field->getNativeFormat() : ($field->isShowTime() ? 'Y-m-d\TH:i:s' : 'Y-m-d')),
                'maxDate' => $field->getMaxDateInputValue($field->isUseNativeTypes() ? $field->getNativeFormat() : ($field->isShowTime() ? 'Y-m-d\TH:i:s' : 'Y-m-d')),
                'enableTime' => $field->isShowTime(),
                'enableDate' => $field->isShowDate(),
            ];
        }

        if ($field instanceof CalculationField) {
            return [
                'calculations' => $field->getCalculations(),
                'decimalCount' => $field->getDecimalCount(),
                'inputType' => $field->getInputType(),
            ];
        }

        if ($field instanceof StripeField) {
            $integration = $field->getIntegration();
            $amountFields = array_filter([
                $field->getAmountField()?->getHandle(),
                $field->getIntervalField()?->getHandle(),
                $field->getIntervalCountField()?->getHandle(),
            ]);

            return [
                // This opaque hash identifies the form, integration, and field to
                // the existing Stripe intent endpoints. It contains no secret key.
                'integration' => HashHelper::hash([
                    $form->getId(),
                    $integration?->getId() ?? 0,
                    $field->getId(),
                ]),
                'publishableKey' => $integration?->getPublicKey(),
                'site' => \Craft::$app->getSites()->getCurrentSite()->handle,
                'paymentType' => $field->getPaymentType(),
                'amountType' => $field->getAmountType(),
                'amountFields' => array_values($amountFields),
                'currency' => $field->getCurrency(),
                'layout' => $field->getLayout(),
                'theme' => $field->getTheme(),
                'floatingLabels' => $field->isFloatingLabels(),
                'intentUrl' => '/freeform/payments/stripe/payment-intents',
                'amountUrlTemplate' => '/freeform/payments/stripe/payment-intents/{paymentIntentId}/amount',
                'checkpointUrl' => \sprintf(
                    '/freeform/api/forms/%s/payments/stripe/checkpoint',
                    $form->getHandle(),
                ),
            ];
        }

        if ($field instanceof SquareField) {
            $integration = $field->getIntegration();

            return [
                // Public Web Payments SDK identifiers plus an opaque Freeform
                // integration hash. Square access tokens remain server-only.
                'applicationId' => $integration?->getApplicationId(),
                'locationId' => $integration?->getLocationId(),
                'sandbox' => $integration?->isUseSandbox(),
                'integration' => HashHelper::hash([
                    $form->getId(),
                    $integration?->getId() ?? 0,
                    $field->getId(),
                ]),
                'amountType' => $field->getAmountType(),
                'amountField' => $field->getAmountField()?->getHandle(),
                'currency' => $field->getCurrency(),
                'paymentUrl' => '/freeform/payments/square/payments',
                'redirectSuccess' => $field->getRedirectSuccess(),
                'redirectFailed' => $field->getRedirectFailed(),
            ];
        }

        if ($field instanceof PayPalField) {
            $integration = $field->getIntegration();

            return [
                // Public PayPal Buttons SDK client id plus an opaque Freeform
                // integration hash. Client secrets remain server-only.
                'clientId' => $integration?->getClientId(),
                'sandbox' => $integration?->isSandbox(),
                'integration' => HashHelper::hash([
                    $form->getId(),
                    $integration?->getId() ?? 0,
                    $field->getId(),
                ]),
                'amountType' => $field->getAmountType(),
                'amountField' => $field->getAmountField()?->getHandle(),
                'currency' => $field->getCurrency(),
                'required' => $field->isRequired(),
                'orderUrl' => '/freeform/payments/paypal/orders',
            ];
        }

        if ($field instanceof MollieField) {
            $integration = $field->getIntegration();

            return [
                // Mollie has no browser SDK credential. Only an opaque Freeform
                // integration hash is exposed; the API key stays server-only.
                'integration' => HashHelper::hash([
                    $form->getId(),
                    $integration?->getId() ?? 0,
                    $field->getId(),
                ]),
                'amountType' => $field->getAmountType(),
                'amountField' => $field->getAmountField()?->getHandle(),
                'currency' => $field->getCurrency(),
                'required' => $field->isRequired(),
                'paymentUrl' => '/freeform/payments/mollie/create',
            ];
        }

        if ($field instanceof FileUploadField) {
            $extensions = $this->filesService->getValidExtensions($field);
            $config = [
                'fileKinds' => $field->getFileKinds(),
                'allowedExtensions' => $extensions,
                'accept' => implode(',', array_map(
                    static fn (string $extension) => '.'.$extension,
                    $extensions
                )),
                'maxFileSizeKB' => $field->getMaxFileSizeKB(),
                'maxFileSizeBytes' => $field->getMaxFileSizeBytes(),
                'maxFiles' => $field->getFileCount(),
                'multiple' => $field->getFileCount() > 1,
            ];

            if ($field->isShowUploadRequirements()) {
                $config['uploadRequirements'] = $field->getUploadRequirementsText();
            }

            if ($field instanceof FileDragAndDropField) {
                $config['accent'] = $field->getAccent();
                $config['theme'] = $field->getTheme();
                $config['placeholder'] = $field->getPlaceholder();
                $config['removeFileMessage'] = $field->getRemoveFileMessage();
                $config['uploadUrl'] = \sprintf(
                    '/freeform/api/forms/%s/files/%s',
                    $form->getHandle(),
                    $field->getHandle()
                );
                $config['deleteUrl'] = \sprintf(
                    '/freeform/api/forms/%s/files/%s/delete',
                    $form->getHandle(),
                    $field->getHandle()
                );
            }

            return $config;
        }

        if ($field instanceof RatingField) {
            return [
                'maxValue' => $field->getMaxValue(),
                'colorIdle' => $field->getColorIdle(),
                'colorHover' => $field->getColorHover(),
                'colorSelected' => $field->getColorSelected(),
            ];
        }

        if ($field instanceof OpinionScaleField) {
            return [
                'legends' => array_map(
                    static fn ($legend) => (string) $legend,
                    $field->getLegends()
                ),
            ];
        }

        if ($field instanceof CardsField) {
            $cards = [];
            foreach ($field->getLayout() as $card) {
                $asset = $card->assetId ? $field->getAsset((int) $card->assetId) : null;
                $cards[] = [
                    'id' => $card->id,
                    'label' => $card->label,
                    'value' => $card->value ?: $card->label,
                    'description' => $card->description,
                    'imageUrl' => $asset ? $field->getSrc($asset) : null,
                ];
            }

            return [
                'maxSelectedValues' => $field->getMaxSelectedValues(),
                'cardsPerRow' => $field->getCardsPerRow(),
                'cards' => $cards,
            ];
        }

        if ($field instanceof ConfirmationField) {
            $target = $field->getTargetField();

            return [
                'targetField' => $target?->getHandle(),
                'targetType' => $target?->getType(),
            ];
        }

        if ($field instanceof RegexField) {
            return [
                'pattern' => $field->getPattern(),
                'message' => $field->getMessage(),
            ];
        }

        if ($field instanceof SignatureField) {
            return [
                'customizeAppearance' => $field->isCustomizeAppearance(),
                'showPenCursor' => $field->isShowPenCursor(),
                'width' => $field->getWidth(),
                'height' => $field->getHeight(),
                'showClearButton' => $field->isShowClearButton(),
                'borderColor' => $field->getBorderColor(),
                'backgroundColor' => $field->getBackgroundColor(),
                'penColor' => $field->getPenColor(),
                'penDotSize' => $field->getPenDotSize(),
            ];
        }

        if ($field instanceof TableField) {
            $columns = [];
            foreach ($field->getTableLayout() as $column) {
                $columns[] = [
                    'label' => $column->label,
                    'type' => $column->type,
                    'value' => $column->value,
                    'options' => $column->options,
                    'placeholder' => $column->placeholder,
                    'checked' => $column->checked,
                    'required' => $column->required,
                    'metadata' => $column->metadata ?? null,
                ];
            }

            return [
                'columns' => $columns,
                'useScript' => $field->isUseScript(),
                'limitRows' => $field->getLimitRows(),
                'maxRows' => $field->getMaxRows(),
                'minRows' => $field->getMinRows(),
                'exactRows' => $field->getExactRows(),
                'addButtonLabel' => $field->getAddButtonLabel(),
                'removeButtonLabel' => $field->getRemoveButtonLabel(),
            ];
        }

        if ($field instanceof ImageField) {
            $assetIds = $field->getAssetId();
            $assetId = $assetIds ? reset($assetIds) : null;
            $asset = $assetId ? $field->getAsset((int) $assetId) : null;

            return [
                'style' => $field->getDisplayStyles(),
                'src' => $asset ? $field->getSrc($asset) : null,
                'srcset' => $asset ? $field->getSrcset($asset) : null,
                'alt' => $asset ? $asset->title : ($field->getLabel() ?: ''),
            ];
        }

        return [];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function serializeOptions(OptionsInterface $field): array
    {
        $options = [];
        foreach ($field->getOptions() as $option) {
            $options[] = [
                'label' => $option->getLabel(),
                'value' => $option->getValue(),
                'checked' => method_exists($option, 'isChecked') ? $option->isChecked() : false,
                'default' => method_exists($option, 'isChecked') ? $option->isChecked() : false,
                'disabled' => false,
                'attributes' => (object) [],
            ];
        }

        return $options;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeValidation(FieldInterface $field): array
    {
        $validation = [];

        if (method_exists($field, 'getMaxLength')) {
            $maxLength = $field->getMaxLength();
            if ($maxLength) {
                $validation['maxLength'] = $maxLength;
            }
        }

        if ($field instanceof RegexField && $field->getPattern()) {
            $validation['pattern'] = $field->getPattern();
            $validation['patternMessage'] = $field->getMessage();
        }

        return $validation;
    }

    private function resolveDefaultValue(FieldInterface $field): mixed
    {
        if (!method_exists($field, 'getDefaultValue')) {
            return null;
        }

        $value = $field->getDefaultValue();

        return \is_scalar($value) || null === $value ? $value : null;
    }
}
