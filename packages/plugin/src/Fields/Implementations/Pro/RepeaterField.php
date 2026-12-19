<?php

namespace Solspace\Freeform\Fields\Implementations\Pro;

use CraftCms\Cms\Support\Url;
use GraphQL\Type\Definition\Type as GqlType;
use Illuminate\Support\Facades\Crypt;
use Solspace\Freeform\Attributes\Field\Type;
use Solspace\Freeform\Attributes\Property\Implementations\Layout\GroupFieldLayoutTransformer;
use Solspace\Freeform\Attributes\Property\Input;
use Solspace\Freeform\Attributes\Property\Section;
use Solspace\Freeform\Attributes\Property\Translatable;
use Solspace\Freeform\Attributes\Property\ValueTransformer;
use Solspace\Freeform\Bundles\Fields\Validation\Helpers\FileUploadValidationHelper;
use Solspace\Freeform\Bundles\GraphQL\Types\FreeformJsonType;
use Solspace\Freeform\Events\Fields\ResolveDefaultValueEvent;
use Solspace\Freeform\Events\Fields\TransformFromPostEvent;
use Solspace\Freeform\Fields\AbstractField;
use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Fields\Implementations\CheckboxesField;
use Solspace\Freeform\Fields\Implementations\CheckboxField;
use Solspace\Freeform\Fields\Implementations\DropdownField;
use Solspace\Freeform\Fields\Implementations\EmailField;
use Solspace\Freeform\Fields\Implementations\FileUploadField;
use Solspace\Freeform\Fields\Implementations\HiddenField;
use Solspace\Freeform\Fields\Implementations\HtmlField;
use Solspace\Freeform\Fields\Implementations\MultipleSelectField;
use Solspace\Freeform\Fields\Implementations\NumberField;
use Solspace\Freeform\Fields\Implementations\RadiosField;
use Solspace\Freeform\Fields\Implementations\TextareaField;
use Solspace\Freeform\Fields\Implementations\TextField;
use Solspace\Freeform\Fields\Interfaces\DefaultValueInterface;
use Solspace\Freeform\Fields\Interfaces\EncryptionInterface;
use Solspace\Freeform\Fields\Interfaces\ExtraFieldInterface;
use Solspace\Freeform\Fields\Interfaces\InputOnlyInterface;
use Solspace\Freeform\Fields\Interfaces\MultiValueInterface;
use Solspace\Freeform\Fields\Interfaces\NestedLayoutInterface;
use Solspace\Freeform\Fields\Interfaces\PersistentValueInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Form\Layout\Layout;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\SignatureHelper;
use Solspace\Freeform\Library\Helpers\TwigHelper;

use function CraftCms\Cms\template;

#[Type(name: 'Repeater', typeShorthand: 'repeater', iconPath: __DIR__.'/../Icons/repeater.svg')]
class RepeaterField extends AbstractField implements ExtraFieldInterface, NestedLayoutInterface
{
    public const MAX_ITEMS = 100;
    public const SAMPLE_TOKEN_PURPOSE = 'freeform-repeater-samples';
    private const MAX_BYTES = 1_000_000;

    #[ValueTransformer(GroupFieldLayoutTransformer::class)]
    #[Section('advanced')]
    #[Input\Hidden]
    protected ?Layout $layout = null;

    #[Section('repeater', 'Repeater')]
    #[Input\Integer(label: 'Minimum items', min: 0, max: self::MAX_ITEMS)]
    protected ?int $minItems = 0;

    #[Section('repeater')]
    #[Input\Integer(label: 'Maximum items', min: 1, max: self::MAX_ITEMS)]
    protected ?int $maxItems = 10;

    #[Section('repeater')]
    #[Input\Integer(label: 'Initial items', min: 0, max: self::MAX_ITEMS)]
    protected ?int $initialItems = 1;

    #[Section('repeater')]
    #[Translatable]
    #[Input\Text(label: 'Item label', instructions: 'Use `{n}` for the item number.')]
    protected string $itemLabel = 'Item {n}';

    #[Section('repeater')]
    #[Translatable]
    #[Input\Text(label: 'Add button label')]
    protected string $addLabel = 'Add item';

    #[Section('repeater')]
    #[Translatable]
    #[Input\Text(label: 'Remove button label', instructions: 'Use `{n}` for the item number.')]
    protected string $removeLabel = 'Remove item {n}';

    /** @var array<int, array<string, AbstractField>> */
    private array $submittedFields = [];
    private array $missingItemKeys = [];
    private ?string $requestError = null;
    private ?string $renderId = null;

    /** @var null|\Closure(string): ?FieldInterface */
    private ?\Closure $resolveExternalConfirmationTarget = null;

    public function getType(): string
    {
        return self::TYPE_REPEATER;
    }

    public function getLayout(): ?Layout
    {
        return $this->layout;
    }

    public function getContentGqlType(): GqlType
    {
        return GqlType::listOf(FreeformJsonType::getType());
    }

    public function getContentGqlMutationArgumentType(): array
    {
        return [
            'type' => $this->getContentGqlType(),
            'description' => 'List of items, each keyed by child field UID.',
        ];
    }

    public function acceptApiValue(mixed $value): void
    {
        if (null === $value) {
            $value = [];
        }

        if (!\is_array($value) || !array_is_list($value)) {
            $this->acceptPost(null);

            return;
        }

        $rows = [];
        foreach ($value as $row) {
            if (!\is_array($row)) {
                $this->acceptPost(null);

                return;
            }

            $rows[] = ['_present' => '1'] + array_map(
                static fn ($value) => \is_scalar($value) ? (string) $value : $value,
                $row,
            );
        }

        $this->acceptPost(['complete' => '1', 'rows' => $rows]);
    }

    public function getMinimum(): int
    {
        return min($this->getMaximum(), max((int) $this->isRequired(), (int) $this->minItems));
    }

    public function getMaximum(): int
    {
        return min(self::MAX_ITEMS, max(1, $this->maxItems ?? 10));
    }

    public function getInitialCount(): int
    {
        return min($this->getMaximum(), max($this->getMinimum(), $this->initialItems ?? 1));
    }

    public function getIdAttribute(): string
    {
        return $this->getRenderId();
    }

    public function getItemLabel(): string
    {
        return $this->translate('itemLabel', $this->itemLabel);
    }

    public function getAddLabel(): string
    {
        return $this->translate('addLabel', $this->addLabel);
    }

    public function getRemoveLabel(): string
    {
        return $this->translate('removeLabel', $this->removeLabel);
    }

    public function setValue(mixed $value): FieldInterface
    {
        if (\is_string($value)) {
            $value = json_decode($value, true);
        }

        $this->submittedFields = [];
        $this->missingItemKeys = [];
        $this->requestError = null;

        return parent::setValue(\is_array($value) ? array_filter($value, 'is_array') : null);
    }

    public function acceptPost(mixed $payload, ?array $previous = null): void
    {
        $isSubmissionEdit = null !== $previous;
        $existingItems = $previous ?? $this->getItems();
        $this->setValue([]);
        if (!\is_array($payload) || !\in_array($payload['complete'] ?? null, ['1', 1], true)) {
            $this->requestError = Freeform::t('This section could not be received in full. Please try again.');

            return;
        }

        $rows = $payload['rows'] ?? [];
        $maximum = max($this->getMaximum(), \count($previous ?? []));
        if (!\is_array($rows) || \count($rows) > $maximum) {
            $this->requestError = Freeform::t('Add no more than {count} items.', ['count' => $this->getMaximum()]);

            return;
        }

        $definitions = $this->getDefinitions();
        foreach ($rows as $index => $row) {
            if (!\is_int($index) || $index < 0 || $index > 2_147_483_647 || !\is_array($row) || !\in_array($row['_present'] ?? null, ['1', 1], true)) {
                $this->requestError = Freeform::t('An item could not be read.');

                return;
            }

            $values = array_diff_key($previous[$index] ?? [], $definitions);
            foreach ($definitions as $uid => $definition) {
                if ($isSubmissionEdit && !$this->canStoreItemValue($definition)) {
                    continue;
                }

                $field = $this->makeField($definition, (string) $index);
                $raw = $row[$uid] ?? null;
                if ($field instanceof PersistentValueInterface && $field instanceof DefaultValueInterface) {
                    $values[$uid] = $existingItems[$index][$uid] ?? $this->resolveDefaultValue($field);

                    continue;
                }

                if ($field instanceof MultiValueInterface) {
                    // Laravel converts blank address inputs to null. Location drops those components when normalizing its value.
                    $allowsNullComponents = $field instanceof LocationField;
                    if (null !== $raw && (!\is_array($raw) || array_filter(
                        $raw,
                        static fn ($item) => !\is_string($item) && !($allowsNullComponents && null === $item),
                    ))) {
                        $this->requestError = Freeform::t('A field in this section has an invalid value.');

                        return;
                    }
                } elseif (null !== $raw && !\is_string($raw)) {
                    $this->requestError = Freeform::t('A field in this section has an invalid value.');

                    return;
                }

                if ($field instanceof FileUploadField && ($isSubmissionEdit || !$field instanceof FileDragAndDropField)) {
                    $retained = (array) ($existingItems[$index][$uid] ?? []);
                    if ($isSubmissionEdit) {
                        $field->setParameters(['repeaterSubmissionEdit' => true]);
                        if (\in_array($payload['retainFiles'][$index][$uid] ?? null, ['1', 1], true)) {
                            $retained = array_values(array_intersect($retained, $raw ?? []));
                        }
                    }

                    $raw = $retained;
                    $field->setValue($raw);
                }

                $event = app(FreeformDispatcher::class)->dispatch(new TransformFromPostEvent(
                    $field,
                    $raw ?? ($field instanceof MultiValueInterface ? [] : ''),
                    fromSubmission: $isSubmissionEdit,
                ));
                if (!$event->isValid) {
                    $this->requestError = Freeform::t('A field in this section has an invalid value.');

                    return;
                }

                $field->setValue($event->getValue());
                $this->submittedFields[$index][$uid] = $field;
                if ($this->canStoreItemValue($field)) {
                    $values[$uid] = $field->getValue();
                }
            }

            $this->value[$index] = $values;
        }

        $encoded = json_encode($this->value);
        if (false === $encoded || \strlen($encoded) > self::MAX_BYTES) {
            $this->requestError = Freeform::t('This section contains too much information to save.');
        }
    }

    public function getValue(): mixed
    {
        return \is_array($this->value) ? array_values($this->value) : [];
    }

    public function getValueAsString(): string
    {
        $definitions = $this->getDefinitions();
        $lines = [];
        foreach ($this->getValue() as $index => $row) {
            $values = [];
            foreach ($row as $uid => $value) {
                if (null === $value || '' === $value || [] === $value) {
                    continue;
                }

                $definition = $definitions[$uid] ?? null;
                if ($definition && !$this->canStoreItemValue($definition)) {
                    continue;
                }

                $text = match (true) {
                    $definition instanceof SignatureField => Freeform::t('Signature provided'),
                    \is_array($value) => implode(', ', $value),
                    default => (string) $value,
                };
                $values[] = (($definitions[$uid] ?? null)?->getLabel() ?? $uid).': '.$text;
            }

            $lines[] = str_replace('{n}', (string) ($index + 1), $this->getItemLabel()).': '.implode(' | ', $values);
        }

        return implode("\n", $lines);
    }

    public function getItemErrors(): array
    {
        $errors = [];
        foreach ($this->submittedFields as $fields) {
            foreach ($fields as $field) {
                if ($field->hasErrors()) {
                    $errors[$field->getHandle()] = $field->getErrors();
                }
            }
        }

        return $errors;
    }

    public function getItems(): array
    {
        return $this->value ?? array_fill(0, $this->getInitialCount(), []);
    }

    /** @return list<string> */
    public function getMissingItemKeys(): array
    {
        return array_map('strval', array_keys($this->missingItemKeys));
    }

    public function isItemMissing(string $index): bool
    {
        return isset($this->missingItemKeys[$index]);
    }

    public function getItemLayout(string $index): array
    {
        $values = $this->value[$index] ?? null;
        $layout = [];
        foreach ($this->getLayout()?->getAllRows() ?? [] as $row) {
            $fields = [];
            foreach ($row->getAllFields() as $definition) {
                if (!$definition instanceof AbstractField || !$this->supportsDefinition($definition)) {
                    continue;
                }

                if (false === $this->getParameters()->useCustomAttributes
                    && !$definition instanceof InputOnlyInterface && !$this->canStoreItemValue($definition)
                ) {
                    continue;
                }

                $uid = $definition->getUid();
                $submitted = $this->submittedFields[$index][$uid] ?? null;
                if ($submitted) {
                    if (false === $this->getParameters()->useCustomAttributes) {
                        $submitted->setParameters(['useCustomAttributes' => false]);
                    }
                    $fields[] = $submitted;

                    continue;
                }

                $field = $this->makeField($definition, $index);
                $value = $this->canStoreItemValue($field) ? ($values[$uid] ?? null) : null;
                if (null === $values && $field instanceof DefaultValueInterface && $this->canStoreItemValue($field)) {
                    $value = $this->resolveDefaultValue($field);
                }

                if ($field instanceof CheckboxField) {
                    $field->setChecked(null === $values ? $field->isCheckedByDefault() : (bool) $value);
                }
                $field->setValue($value ?? ($field instanceof MultiValueInterface ? [] : ''));
                $fields[] = $field;
            }
            $layout[] = $fields;
        }

        return $layout;
    }

    public function getItemUploadField(string $handle): ?FileUploadField
    {
        if (!preg_match('/^'.preg_quote($this->getHandle(), '/').'\[rows\]\[(0|[1-9][0-9]{0,9})\]\[([^\[\]]+)\]$/D', $handle, $parts)
            || (float) $parts[1] > 2_147_483_647
        ) {
            return null;
        }

        [, $item, $uid] = $parts;
        $definition = $this->getDefinitions()[$uid] ?? null;
        if (!$definition instanceof FileUploadField) {
            return null;
        }

        $field = $this->makeField($definition, $item);
        $field->setValue($this->getItems()[$item][$uid] ?? []);

        return $field;
    }

    public function removeSavedUpload(string $handle, int $id): bool
    {
        $field = $this->getItemUploadField($handle);
        if (!$field instanceof FileDragAndDropField || !\in_array($id, $field->getValue(), true)) {
            return false;
        }

        foreach ($this->getItems() as $index => $item) {
            if ($handle === $this->getHandle().'[rows]['.$index.']['.$field->getUid().']') {
                $this->value[$index][$field->getUid()] = array_values(array_diff($field->getValue(), [$id]));

                return true;
            }
        }

        return false;
    }

    /** @return iterable<FileUploadField> */
    public function getStoredUploadFields(): iterable
    {
        $definitions = array_filter($this->getDefinitions(), static fn (AbstractField $field) => $field instanceof FileUploadField);
        foreach ($this->getItems() as $index => $values) {
            foreach (array_intersect_key($values, $definitions) as $uid => $ids) {
                if ($ids) {
                    $field = $this->makeField($definitions[$uid], (string) $index);
                    $field->setValue($ids);

                    yield $field;
                }
            }
        }
    }

    /** @return iterable<FileUploadField> */
    public function getPostedUploadFields(): iterable
    {
        foreach ($this->submittedFields as $fields) {
            foreach ($fields as $field) {
                if ($field instanceof FileUploadField
                    && (!$field instanceof FileDragAndDropField || $field->getParameters()->repeaterSubmissionEdit)
                ) {
                    yield $field;
                }
            }
        }
    }

    public function updateUploadedFiles(FileUploadField $field): void
    {
        foreach ($this->submittedFields as $index => $fields) {
            if (($fields[$field->getUid()] ?? null) === $field) {
                $this->value[$index][$field->getUid()] = $field->getValue();

                return;
            }
        }
    }

    public function getFakerUrl(): ?string
    {
        $form = $this->getForm();
        if (!$form->getId() || !$this->getFakerDefinitions()) {
            return null;
        }

        $reference = json_encode([
            'purpose' => self::SAMPLE_TOKEN_PURPOSE,
            'formId' => $form->getId(),
            'site' => $form->getSiteHandle(),
            'fieldUid' => $this->getUid(),
        ], \JSON_THROW_ON_ERROR);

        return Url::siteUrl('freeform/repeater/sample-values', ['sampleToken' => Crypt::encryptString($reference)], siteId: $form->getSiteId());
    }

    /** @return array<string, string> */
    public function generateFakerValues(): array
    {
        $values = [];
        foreach ($this->getFakerDefinitions() as $uid => $field) {
            $value = $this->resolveDefaultValue($field);
            if (\is_scalar($value)) {
                $values[$uid] = (string) $value;
            }
        }

        return $values;
    }

    public static function supports(string $class): bool
    {
        return \in_array($class, [
            TextField::class,
            TextareaField::class,
            EmailField::class,
            NumberField::class,
            DropdownField::class,
            MultipleSelectField::class,
            CheckboxField::class,
            CheckboxesField::class,
            RadiosField::class,
            WebsiteField::class,
            RegexField::class,
            DatetimeField::class,
            PhoneField::class,
            RangeField::class,
            RatingField::class,
            OpinionScaleField::class,
            LocationField::class,
            FileUploadField::class,
            FileDragAndDropField::class,
            ConfirmationField::class,
            PasswordField::class,
            SignatureField::class,
            ImageField::class,
            HiddenField::class,
            InvisibleField::class,
            CardsField::class,
            HtmlField::class,
            RichTextField::class,
        ], true);
    }

    public function supportsDefinition(FieldInterface $field): bool
    {
        return self::supports($field::class) && (!$field instanceof EncryptionInterface || !$field->isEncrypted());
    }

    /** @param \Closure(string): ?FieldInterface $resolveExternalTarget */
    public function validateForSubmissionEdit(Form $form, \Closure $resolveExternalTarget): void
    {
        $this->resolveExternalConfirmationTarget = $resolveExternalTarget;

        try {
            $this->validate($form);
        } finally {
            $this->resolveExternalConfirmationTarget = null;
        }
    }

    public function getConfirmationTarget(ConfirmationField $confirm): ?FieldInterface
    {
        $target = $confirm->getTargetField();
        if (!$target) {
            return null;
        }

        $uid = $target->getUid();
        foreach ($this->submittedFields as $fields) {
            if (($fields[$confirm->getUid()] ?? null) === $confirm) {
                return $fields[$uid] ?? (
                    $this->resolveExternalConfirmationTarget
                        ? ($this->resolveExternalConfirmationTarget)($uid)
                        : $this->getForm()->get($uid)
                );
            }
        }

        return null;
    }

    protected function validateValue(Form $form): void
    {
        if ($this->requestError) {
            $this->addError($this->requestError);

            return;
        }

        $minimum = $this->getMinimum();
        if ($minimum > 0) {
            $items = $this->getItems();
            $blankItems = $this->getBlankItemKeys($items);
            $missing = $minimum - (\count($items) - \count($blankItems));
            if ($missing > 0) {
                $this->missingItemKeys = array_fill_keys(\array_slice($blankItems, 0, $missing), true);
                $this->addError(Freeform::t('Enter a value in each of at least {count} items.', ['count' => $minimum]));
            }
        }

        foreach ($this->submittedFields as $index => $fields) {
            foreach ($fields as $uid => $field) {
                $field->validate($form);
                if ($field instanceof SignatureField && $field->getValue() && !SignatureHelper::decodeImage($field->getValue())) {
                    $field->addError(Freeform::t('Please provide a valid signature.'));
                }
                if ($this->canStoreItemValue($field)) {
                    $this->value[$index][$uid] = $field->getValue();
                }
            }
        }

        foreach ($this->submittedFields as $fields) {
            foreach ($fields as $field) {
                if (!$this->canStoreItemValue($field)) {
                    $field->setValue('');
                }
            }
        }

        if ($this->getItemErrors()) {
            $this->addError(Freeform::t('Review the highlighted fields in this section.'));
        }
    }

    protected function getLabelHtml(): string
    {
        return '';
    }

    protected function getInputHtml(): string
    {
        return template(
            'freeform/_components/fields/repeater',
            [
                'field' => $this,
                'controlPanel' => false === $this->getParameters()->useCustomAttributes && request()->isCpRequest(),
            ],
        );
    }

    private function getBlankItemKeys(array $items): array
    {
        $definitions = $this->getDefinitions();
        $blank = [];
        foreach ($items as $key => $item) {
            foreach (array_intersect_key($item, $definitions) as $uid => $value) {
                if ($definitions[$uid] instanceof HiddenField) {
                    continue;
                }

                foreach ((array) $value as $answer) {
                    if (\is_scalar($answer) && '' !== trim((string) $answer)) {
                        continue 3;
                    }
                }
            }

            foreach ($this->submittedFields[$key] ?? [] as $field) {
                if (($field instanceof PasswordField && '' !== (string) $field->getValue())
                    || ($field instanceof FileUploadField && array_filter((array) (FileUploadValidationHelper::getPostedFiles($field->getHandle())['tmp_name'] ?? []), static fn ($path) => \is_string($path) && '' !== $path))
                ) {
                    continue 2;
                }
            }

            $blank[] = $key;
        }

        return $blank;
    }

    private function getDefinitions(): array
    {
        $fields = [];
        foreach ($this->getLayout()?->getAllRows() ?? [] as $row) {
            foreach ($row->getAllFields() as $field) {
                if ($field instanceof AbstractField
                    && (!$field instanceof InputOnlyInterface || $field instanceof CheckboxField)
                    && $this->supportsDefinition($field)
                ) {
                    $fields[$field->getUid()] = $field;
                }
            }
        }

        return $fields;
    }

    /** @return array<string, AbstractField&DefaultValueInterface> */
    private function getFakerDefinitions(): array
    {
        return array_filter(
            $this->getDefinitions(),
            fn (AbstractField $field) => $field instanceof DefaultValueInterface
                && !$field instanceof CheckboxField
                && !$field instanceof PersistentValueInterface
                && $this->canStoreItemValue($field)
                && TwigHelper::isFakerValue($field->getDefaultValue()),
        );
    }

    private function canStoreItemValue(AbstractField $field): bool
    {
        return $field->canStoreValues()
            && !($field instanceof ConfirmationField && false === $field->getTargetField()?->canStoreValues());
    }

    private function resolveDefaultValue(AbstractField&DefaultValueInterface $field): mixed
    {
        $event = app(FreeformDispatcher::class)->dispatch(new ResolveDefaultValueEvent($field, $field->getDefaultValue()));

        return $event->getValue();
    }

    private function makeField(AbstractField $definition, string $index): AbstractField
    {
        $name = \sprintf('%s[rows][%s][%s]', $this->getHandle(), $index, $definition->getUid());
        $fieldId = $this->getRenderId().'-'.$index.'-'.$definition->getUid();

        $field = $definition->forRepeatedItem($this, $name, $fieldId);
        if (false === $this->getParameters()->useCustomAttributes) {
            $field->setParameters(['useCustomAttributes' => false]);
        }

        return $field;
    }

    private function getRenderId(): string
    {
        return $this->renderId ??= 'ff-repeater-'.bin2hex(random_bytes(6));
    }
}
