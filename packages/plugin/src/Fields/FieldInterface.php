<?php

/**
 * Freeform for Craft CMS.
 *
 * @author        Solspace, Inc.
 * @copyright     Copyright (c) 2008-2026, Solspace, Inc.
 *
 * @see           https://docs.solspace.com/craft/freeform
 *
 * @license       https://docs.solspace.com/license-agreement
 */

namespace Solspace\Freeform\Fields;

use GraphQL\Type\Definition\Type;
use Solspace\Freeform\Events\Fields\CompileFieldAttributesEvent;
use Solspace\Freeform\Events\Fields\FieldPropertiesEvent;
use Solspace\Freeform\Events\Fields\RenderContainerEvent;
use Solspace\Freeform\Events\Fields\RenderErrorsEvent;
use Solspace\Freeform\Events\Fields\RenderInputEvent;
use Solspace\Freeform\Events\Fields\RenderInstructionsEvent;
use Solspace\Freeform\Events\Fields\RenderLabelEvent;
use Solspace\Freeform\Events\Fields\SetParametersEvent;
use Solspace\Freeform\Events\Fields\TransformForStorageEvent;
use Solspace\Freeform\Events\Fields\TransformFromDatabaseEvent;
use Solspace\Freeform\Events\Fields\TransformFromPostEvent;
use Solspace\Freeform\Events\Fields\TransformFromStorageEvent;
use Solspace\Freeform\Events\Fields\ValidateEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Attributes\FieldAttributesCollection;
use Twig\Markup;

interface FieldInterface
{
    /**
     * @deprecated 6.0.0 Listen for {@see TransformFromPostEvent} via FreeformDispatcher
     */
    public const EVENT_TRANSFORM_FROM_POST = 'transform-from-post';

    /**
     * @deprecated 6.0.0 Listen for {@see TransformFromStorageEvent} via FreeformDispatcher
     */
    public const EVENT_TRANSFORM_FROM_STORAGE = 'transform-from-storage';

    /**
     * @deprecated 6.0.0 Listen for {@see TransformForStorageEvent} via FreeformDispatcher
     */
    public const EVENT_TRANSFORM_FOR_STORAGE = 'transform-for-storage';

    /**
     * @deprecated 6.0.0 Listen for {@see TransformFromDatabaseEvent} via FreeformDispatcher
     */
    public const EVENT_TRANSFORM_FROM_DATABASE = 'transform-from-database';

    public const EVENT_BEFORE_SAVE = 'before-save';
    public const EVENT_AFTER_SAVE = 'after-save';

    /**
     * @deprecated 6.0.0 Listen for {@see RenderContainerEvent} via FreeformDispatcher
     */
    public const EVENT_RENDER_CONTAINER = 'render-container';

    /**
     * @deprecated 6.0.0 Listen for {@see RenderInputEvent} via FreeformDispatcher
     */
    public const EVENT_RENDER_INPUT = 'render-input';

    /**
     * @deprecated 6.0.0 Listen for {@see RenderLabelEvent} via FreeformDispatcher
     */
    public const EVENT_RENDER_LABEL = 'render-label';

    /**
     * @deprecated 6.0.0 Listen for {@see RenderErrorsEvent} via FreeformDispatcher
     */
    public const EVENT_RENDER_ERRORS = 'render-errors';

    /**
     * @deprecated 6.0.0 Listen for {@see RenderInstructionsEvent} via FreeformDispatcher
     */
    public const EVENT_RENDER_INSTRUCTIONS = 'render-instructions';

    /**
     * @deprecated 6.0.0 Listen for {@see CompileFieldAttributesEvent} via FreeformDispatcher
     */
    public const EVENT_COMPILE_ATTRIBUTES = 'compile-attributes';

    /**
     * @deprecated 6.0.0 Listen for {@see SetParametersEvent} via FreeformDispatcher
     */
    public const EVENT_SET_PARAMETERS = 'set-parameters';

    /**
     * @deprecated 6.0.0 Listen for {@see ValidateEvent} via FreeformDispatcher
     */
    public const EVENT_VALIDATE = 'validate';

    /**
     * @deprecated 6.0.0 Listen for {@see FieldPropertiesEvent} via FreeformDispatcher
     */
    public const EVENT_AFTER_SET_PROPERTIES = 'after-set-properties';

    public const TYPE_TEXT = 'text';
    public const TYPE_TEXTAREA = 'textarea';
    public const TYPE_HIDDEN = 'hidden';
    public const TYPE_SELECT = 'dropdown';
    public const TYPE_MULTIPLE_SELECT = 'multiple-select';
    public const TYPE_CHECKBOX = 'checkbox';
    public const TYPE_CHECKBOX_GROUP = 'checkboxes';
    public const TYPE_CALCULATION = 'calculation';
    public const TYPE_RADIO_GROUP = 'radios';
    public const TYPE_HTML = 'html';
    public const TYPE_SUMMARY = 'summary';
    public const TYPE_SUBMIT = 'submit';
    public const TYPE_SAVE = 'save';
    public const TYPE_DYNAMIC_RECIPIENTS = 'dynamic-recipients';
    public const TYPE_EMAIL = 'email';
    public const TYPE_FILE = 'file';
    public const TYPE_FILE_DRAG_AND_DROP = 'file-dnd';
    public const TYPE_PASSWORD = 'password';
    public const TYPE_RICH_TEXT = 'rich-text';
    public const TYPE_DATETIME = 'datetime';
    public const TYPE_NUMBER = 'number';
    public const TYPE_RANGE = 'range';
    public const TYPE_PHONE = 'phone';
    public const TYPE_LOCATION = 'location';
    public const TYPE_WEBSITE = 'website';
    public const TYPE_RATING = 'rating';
    public const TYPE_REGEX = 'regex';
    public const TYPE_CONFIRMATION = 'confirm';
    public const TYPE_OPINION_SCALE = 'opinion-scale';
    public const TYPE_SIGNATURE = 'signature';
    public const TYPE_TABLE = 'table';
    public const TYPE_INVISIBLE = 'invisible';
    public const TYPE_CARDS = 'cards';
    public const TYPE_IMAGE = 'image';
    public const TYPE_GROUP = 'group';
    public const TYPE_REPEATER = 'repeater';
    public const TYPE_CREDIT_CARD_DETAILS = 'credit-card';
    public const TYPE_CREDIT_CARD_NUMBER = 'cc-number';
    public const TYPE_CREDIT_CARD_EXPIRY = 'cc-expiry';
    public const TYPE_CREDIT_CARD_CVC = 'cc-cvc';

    public function getForm(): Form;

    public function getParentField(): ?self;

    public function setParentField(self $field): self;

    public function getType(): string;

    public function getValue(): mixed;

    public function setValue(mixed $value): self;

    public function getValueAsString(): string;

    public function getReadableOutputValue(): Markup|string;

    public function getId(): ?int;

    public function getUid(): ?string;

    public function getRowId(): ?int;

    public function getRowUid(): ?string;

    public function getOrder(): ?int;

    public function getHandle(): ?string;

    public function getContentGqlHandle(): ?string;

    public function getLabel(): ?string;

    public function getInstructions(): ?string;

    public function isRequired(): bool;

    public function getRequiredErrorMessage(): ?string;

    public function getErrors(): ?array;

    public function hasErrors(): bool;

    public function addError(...$error): AbstractField;

    public function addErrors(array $errors): AbstractField;

    public function render(): Markup;

    public function renderLabel(): Markup;

    public function renderInput(): Markup;

    public function renderErrors(): Markup;

    public function isValid(): bool;

    public function canRender(): bool;

    public function canStoreValues(): bool;

    public function getContentGqlDescription(): array;

    public function getContentGqlType(): array|Type;

    public function getContentGqlMutationArgumentType(): array|Type;

    public function includeInGqlSchema(): bool;

    public function setParameters(?array $parameters = null): void;

    public function getAttributes(): FieldAttributesCollection;

    public function implements(string ...$interfaces): bool;
}
