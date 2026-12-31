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

namespace Solspace\Freeform\Form;

use Carbon\Carbon;
use CraftCms\Cms\Support\Template;
use CraftCms\Cms\User\Elements\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Attributes\Form\Type;
use Solspace\Freeform\Bundles\Form\FormUserProvider;
use Solspace\Freeform\Bundles\Form\Limiting\FormSchedule;
use Solspace\Freeform\Bundles\Form\Limiting\SubmissionLimit;
use Solspace\Freeform\Bundles\Translations\TranslationProvider;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\Fields\TransformFromPostEvent;
use Solspace\Freeform\Events\Forms\AfterAsyncSpamValidationEvent;
use Solspace\Freeform\Events\Forms\AfterFieldValidationEvent;
use Solspace\Freeform\Events\Forms\AfterHandleRequestEvent;
use Solspace\Freeform\Events\Forms\AfterResetEvent;
use Solspace\Freeform\Events\Forms\AfterSubmitAttemptEvent;
use Solspace\Freeform\Events\Forms\AfterSubmitEvent;
use Solspace\Freeform\Events\Forms\AfterValidateEvent;
use Solspace\Freeform\Events\Forms\AttachFormAttributesEvent;
use Solspace\Freeform\Events\Forms\BeforeHandleRequestEvent;
use Solspace\Freeform\Events\Forms\BeforeResetEvent;
use Solspace\Freeform\Events\Forms\BeforeValidateEvent;
use Solspace\Freeform\Events\Forms\CollectScriptsEvent;
use Solspace\Freeform\Events\Forms\CreateSubmissionEvent;
use Solspace\Freeform\Events\Forms\DisableFunctionalityEvent;
use Solspace\Freeform\Events\Forms\DuplicateCheckEvent;
use Solspace\Freeform\Events\Forms\FormLoadedEvent;
use Solspace\Freeform\Events\Forms\GetCustomPropertyEvent;
use Solspace\Freeform\Events\Forms\OutputAsJsonEvent;
use Solspace\Freeform\Events\Forms\PersistStateEvent;
use Solspace\Freeform\Events\Forms\QuickLoadEvent;
use Solspace\Freeform\Events\Forms\RegisterContextEvent;
use Solspace\Freeform\Events\Forms\RenderAfterClosingTagEvent;
use Solspace\Freeform\Events\Forms\RenderAfterOpenTagEvent;
use Solspace\Freeform\Events\Forms\RenderBeforeClosingTagEvent;
use Solspace\Freeform\Events\Forms\RenderBeforeOpenTagEvent;
use Solspace\Freeform\Events\Forms\RenderCaptchasEvent;
use Solspace\Freeform\Events\Forms\SetFieldValuesEvent;
use Solspace\Freeform\Events\Forms\SetPropertiesEvent;
use Solspace\Freeform\Events\Forms\StoreSubmissionEvent;
use Solspace\Freeform\Events\Forms\SubmitEvent;
use Solspace\Freeform\Fields\AbstractField;
use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Fields\Implementations\CheckboxField;
use Solspace\Freeform\Fields\Implementations\Pro\RepeaterField;
use Solspace\Freeform\Fields\Implementations\Pro\TableField;
use Solspace\Freeform\Fields\Interfaces\FileUploadInterface;
use Solspace\Freeform\Fields\Interfaces\PersistentValueInterface;
use Solspace\Freeform\Form\Bags\PropertyBag;
use Solspace\Freeform\Form\Layout\FormLayout;
use Solspace\Freeform\Form\Layout\Page;
use Solspace\Freeform\Form\Settings\Implementations\BehaviorSettings;
use Solspace\Freeform\Form\Settings\Settings;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Attributes\FormAttributesCollection;
use Solspace\Freeform\Library\Collections\FieldCollection;
use Solspace\Freeform\Library\Collections\PageCollection;
use Solspace\Freeform\Library\Collections\RowCollection;
use Solspace\Freeform\Library\Database\FormHandlerInterface;
use Solspace\Freeform\Library\Database\SubmissionHandlerInterface;
use Solspace\Freeform\Library\DataObjects\DisabledFunctionality;
use Solspace\Freeform\Library\DataObjects\FormActionInterface;
use Solspace\Freeform\Library\DataObjects\Relations;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\FileUploads\FileUploadHandlerInterface;
use Solspace\Freeform\Library\FormTypes\FormTypeInterface;
use Solspace\Freeform\Library\Helpers\AttributeHelper;
use Solspace\Freeform\Library\Serialization\Normalizers\CustomNormalizerInterface;
use Solspace\Freeform\Library\Templates\FormTwigScope;
use Symfony\Component\PropertyAccess\PropertyAccessor;
use Symfony\Component\Serializer\Attribute\Ignore;
use Twig\Markup;

abstract class Form implements \Stringable, FormTypeInterface, \IteratorAggregate, CustomNormalizerInterface, \JsonSerializable
{
    public const HASH_KEY = 'hash';
    public const ACTION_KEY = 'freeform-action';
    public const SUBMISSION_FLASH_KEY = 'freeform_submission_flash';

    /**
     * @deprecated 6.0.0 Listen for {@see GraphQLRequestEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_GRAPHQL_REQUEST = 'graphql-request';

    /**
     * @deprecated 6.0.0 Listen for {@see HeadlessRequestEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_HEADLESS_REQUEST = 'headless-request';

    /**
     * @deprecated 6.0.0 Listen for {@see FormLoadedEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_FORM_LOADED = 'form-loaded';

    /**
     * @deprecated 6.0.0 Listen for {@see DuplicateCheckEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_CHECK_DUPLICATE = 'check-duplicate';

    /**
     * @deprecated 6.0.0 Listen for {@see StoreSubmissionEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_ON_STORE_SUBMISSION = 'on-store-submission';

    /**
     * @deprecated 6.0.0 Listen for {@see RegisterContextEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_REGISTER_CONTEXT = 'register-context';

    /**
     * @deprecated 6.0.0 Listen for {@see RenderBeforeOpenTagEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_RENDER_BEFORE_OPEN_TAG = 'render-before-opening-tag';

    /**
     * @deprecated 6.0.0 Listen for {@see RenderAfterOpenTagEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_RENDER_AFTER_OPEN_TAG = 'render-after-opening-tag';

    /**
     * @deprecated 6.0.0 Listen for {@see RenderBeforeClosingTagEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_RENDER_BEFORE_CLOSING_TAG = 'render-before-closing-tag';

    /**
     * @deprecated 6.0.0 Listen for {@see RenderAfterClosingTagEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_RENDER_AFTER_CLOSING_TAG = 'render-after-closing-tag';

    /**
     * @deprecated 6.0.0 Listen for {@see RenderCaptchasEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_RENDER_CAPTCHAS = 'render-captchas';

    /**
     * @deprecated 6.0.0 Listen for {@see CollectScriptsEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_COLLECT_SCRIPTS = 'collect-scripts';

    /**
     * @deprecated 6.0.0 Listen for {@see OutputAsJsonEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_OUTPUT_AS_JSON = 'output-as-json';

    /**
     * @deprecated 6.0.0 Listen for {@see SetPropertiesEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_SET_PROPERTIES = 'set-properties';

    /**
     * @deprecated 6.0.0 Listen for {@see SetFieldValuesEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_SET_FIELD_VALUES = 'set-field-values';

    /**
     * @deprecated 6.0.0 Listen for {@see SubmitEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_SUBMIT = 'submit';

    /**
     * @deprecated 6.0.0 Listen for {@see SubmitResponseEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_ON_SUBMIT_RESPONSE = 'on-submit-response';

    /**
     * @deprecated 6.0.0 Listen for {@see AfterSubmitEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_AFTER_SUBMIT = 'after-submit';

    /**
     * @deprecated 6.0.0 Listen for {@see AfterSubmitAttemptEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_AFTER_SUBMIT_ATTEMPT = 'after-submit-attempt';

    /**
     * @deprecated 6.0.0 Listen for {@see AfterAsyncSpamValidationEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_AFTER_ASYNC_SPAM_VALIDATION = 'after-async-spam-validation';

    /**
     * @deprecated 6.0.0 Listen for {@see BeforeValidateEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_BEFORE_VALIDATE = 'before-validate';

    /**
     * @deprecated 6.0.0 Listen for {@see AfterValidateEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_AFTER_VALIDATE = 'after-validate';

    /**
     * @deprecated 6.0.0 Listen for {@see AttachFormAttributesEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_ATTACH_TAG_ATTRIBUTES = 'attach-tag-attributes';

    /**
     * @deprecated 6.0.0 Listen for {@see BeforeHandleRequestEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_BEFORE_HANDLE_REQUEST = 'before-handle-request';

    /**
     * @deprecated 6.0.0 Listen for {@see AfterHandleRequestEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_AFTER_HANDLE_REQUEST = 'after-handle-request';

    /**
     * @deprecated 6.0.0 Listen for {@see BeforeResetEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_BEFORE_RESET = 'before-reset-form';

    /**
     * @deprecated 6.0.0 Listen for {@see AfterResetEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_AFTER_RESET = 'after-reset-form';

    /**
     * @deprecated 6.0.0 Listen for {@see PersistStateEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_PERSIST_STATE = 'persist-state';

    /**
     * @deprecated 6.0.0 Listen for {@see ReturnUrlEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_GENERATE_RETURN_URL = 'generate-return-url';

    /**
     * @deprecated 6.0.0 Listen for {@see PrepareAjaxResponsePayloadEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_PREPARE_AJAX_RESPONSE_PAYLOAD = 'prepare-ajax-response-payload';

    /**
     * @deprecated 6.0.0 Listen for {@see CreateSubmissionEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_CREATE_SUBMISSION = 'create-submission';

    /**
     * @deprecated 6.0.0 Listen for {@see SendNotificationsEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_SEND_NOTIFICATIONS = 'send-notifications';

    /**
     * @deprecated 6.0.0 Listen for {@see GetCustomPropertyEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_GET_CUSTOM_PROPERTY = 'get-custom-property';

    /**
     * @deprecated 6.0.0 Listen for {@see QuickLoadEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_QUICK_LOAD = 'quick-load';

    /**
     * @deprecated 6.0.0 Listen for {@see ContextRetrievalEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_CONTEXT_RETRIEVAL = 'context-retrieval';

    /**
     * @deprecated 6.0.0 Listen for {@see DisableFunctionalityEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_DISABLE_FUNCTIONALITY = 'disable-functionality';

    public const PROPERTY_STORED_VALUES = 'storedValues';
    public const PROPERTY_PAGE_INDEX = 'pageIndex';
    public const PROPERTY_PAGE_HISTORY = 'pageHistory';
    public const PROPERTY_SPAM_REASONS = 'spamReasons';
    public const PROPERTY_ASYNC_SPAM_VALIDATED = 'asyncSpamValidated';
    public const PROPERTY_FIELD_ID_PREFIX = 'autoFieldIdPrefix';

    public const RETURN_URI_KEY = 'formReturnUrl';
    public const SOURCE_URL_KEY = 'formSourceUrl';

    public const DATA_DISABLE = 'disable';
    public const DATA_RELATIONS = 'relations';

    protected FormLayout $layout;
    protected FormAttributesCollection $attributes;
    private PropertyBag $propertyBag;
    private bool $renderContextRegistered = false;

    private bool $preview = false;

    private ?int $id;
    private ?string $uid;
    private ?string $uniqueId;

    // TODO: create a collection to handle error messages
    private array $errors = [];

    // TODO: create a collection to handle form actions
    /** @var FormActionInterface[] */
    private array $actions = [];

    private bool $finished = false;
    private bool $valid = false;
    private array|bool $disableFunctionality = false;
    private bool $disableAjaxReset = false;
    private bool $pagePosted = false;
    private bool $navigatingBack = false;
    private bool $formPosted = false;
    private bool $duplicate = false;
    private bool $graphqlPosted = false;
    private bool $headlessPosted = false;
    private array $graphqlArguments = [];

    private Carbon $dateCreated;
    private Carbon $dateUpdated;

    private ?int $createdByUserId;
    private ?int $updatedByUserId;

    private ?Carbon $dateArchived;

    private ?Submission $submission = null;

    private ?int $siteId = null;
    private ?string $siteUid = null;
    private ?string $siteName = null;
    private ?string $siteHandle = null;
    private int $legacyTwigScopes;
    private ?string $legacyReturnUrlSource = null;
    private ?int $advancedPostForwardingIntegrationId;
    private ?string $advancedPostForwardingUrlHash;

    public function __construct(
        array $config,
        private Settings $settings,
        private PropertyAccessor $accessor,
        private TranslationProvider $translationProvider,
    ) {
        $this->id = $config['id'] ?? null;
        $this->uid = $config['uid'] ?? null;
        $this->uniqueId = $config['uniqueId'] ?? null;

        $this->dateCreated = new Carbon($config['dateCreated'] ?? 'now');
        $this->dateUpdated = new Carbon($config['dateUpdated'] ?? 'now');

        $this->createdByUserId = $config['createdByUserId'] ?? null;
        $this->updatedByUserId = $config['updatedByUserId'] ?? null;

        $this->dateArchived = $config['dateArchived'] ?? null ? new Carbon($config['dateArchived']) : null;

        $this->propertyBag = new PropertyBag($this);
        $this->attributes = new FormAttributesCollection();
        $this->attributes->merge($settings->getGeneral()->attributes);

        $this->siteId = $config['siteId'] ?? null;
        $this->siteUid = $config['siteUid'] ?? null;
        $this->siteName = $config['siteName'] ?? null;
        $this->siteHandle = $config['siteHandle'] ?? null;
        $this->legacyTwigScopes = FormTwigScope::fromMetadata($config['metadata'] ?? null);
        foreach (FormTwigScope::cases() as $scope) {
            $settings->getGeneral()->{$scope->setting()} = $this->allowsLegacyTwig($scope);
        }
        $this->legacyReturnUrlSource = $config['legacyReturnUrlSource'] ?? null;
        $advancedIntegration = $config['advancedPostForwardingIntegrationId'] ?? null;
        $this->advancedPostForwardingIntegrationId = null !== $advancedIntegration ? (int) $advancedIntegration : null;
        $this->advancedPostForwardingUrlHash = $config['advancedPostForwardingUrlHash'] ?? null;
        $behavior = $settings->getBehavior();
        $behavior->returnUrlAllowedOrigins = (string) ($config['returnUrlAllowedOrigins'] ?? '');
        $behavior->allowAdvancedReturnUrlTwig = (bool) ($config['allowAdvancedReturnUrlTwig'] ?? false);
        $behavior->allowAdvancedSaveRedirectTwig = (bool) ($config['allowAdvancedSaveRedirectTwig'] ?? false);

        $this->dispatcher()->dispatch(new FormLoadedEvent($this));
    }

    public function __toString(): string
    {
        return $this->getName();
    }

    public function __get(string $name)
    {
        $generalSettings = $this->getSettings()->getGeneral();
        if ($this->accessor->isReadable($generalSettings, $name)) {
            return $this->accessor->getValue($generalSettings, $name);
        }

        $event = $this->dispatcher()->dispatch(new GetCustomPropertyEvent($this, $name));

        if ($event->getIsSet()) {
            return $event->getValue();
        }
    }

    public function __isset(string $name): bool
    {
        $event = $this->dispatcher()->dispatch(new GetCustomPropertyEvent($this, $name));

        return $event->getIsSet();
    }

    public function allowsLegacyTwig(FormTwigScope $scope): bool
    {
        return $scope->enabled($this->legacyTwigScopes ?? 0);
    }

    public function get(mixed $fieldIdentificator): ?FieldInterface
    {
        return $this->getLayout()->getField($fieldIdentificator);
    }

    public function hasFieldType(string $type): bool
    {
        return $this->getLayout()->getFields()->hasFieldType($type);
    }

    public function getProperties(): PropertyBag
    {
        return $this->propertyBag;
    }

    public function getAttributes(): FormAttributesCollection
    {
        return $this->attributes;
    }

    public function getSettings(): Settings
    {
        return $this->settings;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUid(): string
    {
        return $this->uid ?? '';
    }

    public function getUniqueId(): ?string
    {
        return $this->uniqueId;
    }

    public function getType(): string
    {
        $reflection = new \ReflectionClass($this);
        $attribute = AttributeHelper::findAttribute($reflection, Type::class);

        return $attribute->name ?? 'Regular';
    }

    public function getName(): string
    {
        return $this->translationProvider->getTranslation(
            $this,
            'general',
            'name',
            $this->getSettings()->getGeneral()->name,
        );
    }

    public function getHandle(): string
    {
        return $this->getSettings()->getGeneral()->handle;
    }

    public function getColor(): string
    {
        return $this->getSettings()->getGeneral()->color;
    }

    public function getIcon(): string
    {
        return $this->getSettings()->getGeneral()->icon;
    }

    public function getIconSvg(): ?Markup
    {
        return Freeform::getInstance()->formIcons->getMarkup($this->getIcon());
    }

    public function getHash(): string
    {
        return $this->getProperties()->get(self::HASH_KEY, '');
    }

    public function getDescription(): string
    {
        return $this->translationProvider->getTranslation(
            $this,
            'general',
            'description',
            $this->getSettings()->getGeneral()->description,
        );
    }

    public function getCurrentPage(): Page
    {
        return $this->getLayout()->getPages()->getByIndex($this->getCurrentPageIndex());
    }

    public function getNextPage(): Page
    {
        return $this->layout->getPages()->getByIndex(
            $this->propertyBag->get(self::PROPERTY_PAGE_INDEX, 0) + 1
        );
    }

    public function getCurrentPageIndex(): int
    {
        return $this->propertyBag->get(self::PROPERTY_PAGE_INDEX, 0);
    }

    public function getRows(): RowCollection
    {
        return $this->getCurrentPage()->getRows();
    }

    public function getStopSubmissionsAfter(): ?\DateTime
    {
        $behavior = $this->getSettings()->getBehavior();

        return false === $behavior->scheduleEnabled ? null : $behavior->stopSubmissionsAfter;
    }

    public function getFields(): FieldCollection
    {
        return $this->getCurrentPage()->getFields();
    }

    public function getReturnUrl(): string
    {
        return $this->getSettings()->getBehavior()->returnUrl;
    }

    #[Ignore]
    public function getAdvancedPostForwardingIntegrationId(): ?int
    {
        return $this->advancedPostForwardingIntegrationId;
    }

    #[Ignore]
    public function getAdvancedPostForwardingUrlHash(): ?string
    {
        return $this->advancedPostForwardingUrlHash;
    }

    #[Ignore]
    public function getLegacyReturnUrlSource(): ?string
    {
        return $this->legacyReturnUrlSource;
    }

    #[Ignore]
    public function allowsAdvancedSaveRedirectTwig(): bool
    {
        return $this->settings->getBehavior()->allowAdvancedSaveRedirectTwig
            && Freeform::getInstance()->settings->getSettingsModel()->getAdvancedSaveRedirectTwigEnabled();
    }

    public function getAnchor(): string
    {
        $hash = $this->getHash();
        $id = $this->getProperties()->get('id', $this->getId());
        $hashedId = substr(sha1($id.$this->getHandle()), 0, 6);

        return "{$hashedId}-form-{$hash}";
    }

    public function isAjaxEnabled(): bool
    {
        return $this->getSettings()->getBehavior()->ajax;
    }

    public function isIntegrationEnabled(string $integrationHandle): ?bool
    {
        static $integrationStateMap = [];

        if (!isset($integrationStateMap[$this->getId()])) {
            $integrationStateMap[$this->getId()] = DB::table('freeform_forms_integrations as fi')
                ->join('freeform_integrations as i', 'i.id', '=', 'fi.integrationId')
                ->where('fi.formId', $this->getId())
                ->pluck('fi.enabled', 'i.handle')
                ->all()
            ;
        }

        $result = $integrationStateMap[$this->getId()][$integrationHandle] ?? null;
        if (null !== $result) {
            return (bool) $result;
        }

        return null;
    }

    public function isCaptchaEnabled(): bool
    {
        if ($this->isDisabled()->captchas) {
            return false;
        }

        return true;
    }

    public function isMultiPage(): bool
    {
        return \count($this->getPages()) > 1;
    }

    public function getPages(): PageCollection
    {
        return $this->getLayout()->getPages();
    }

    public function getLayout(): FormLayout
    {
        if (!isset($this->layout)) {
            $this->layout = Freeform::getInstance()->formLayouts->getLayout($this);
        }

        return $this->layout;
    }

    public function getFieldErrors(): array
    {
        $fieldErrors = [];
        foreach ($this->getLayout()->getFields() as $field) {
            if ($field->hasErrors()) {
                $fieldErrors[$field->getHandle()] = $field->getErrors();
                if ($field instanceof RepeaterField) {
                    $fieldErrors += $field->getItemErrors();
                }
            }
        }

        return $fieldErrors;
    }

    public function getErrors(): array
    {
        return $this->errors;
    }

    public function addError(string $message): self
    {
        $this->errors[] = $message;

        return $this;
    }

    /**
     * @return FormActionInterface[]
     */
    public function getActions(): array
    {
        return $this->actions ?? [];
    }

    public function addAction(FormActionInterface $action): self
    {
        $this->actions[] = $action;

        return $this;
    }

    public function addErrors(array $messages): self
    {
        $this->errors = array_merge($this->errors, $messages);

        return $this;
    }

    public function isMarkedAsSpam(): bool
    {
        return !empty($this->getSpamReasons());
    }

    public function isAsyncSpamValidated(): bool
    {
        return (bool) $this->getProperties()->get(self::PROPERTY_ASYNC_SPAM_VALIDATED, false);
    }

    public function markAsyncSpamValidated(): self
    {
        $this->getProperties()->set(self::PROPERTY_ASYNC_SPAM_VALIDATED, true);

        return $this;
    }

    public function removeMarkedAsSpam(): self
    {
        $this->getProperties()->set(self::PROPERTY_SPAM_REASONS, []);

        return $this;
    }

    public function getSpamReasons(): array
    {
        return $this->getProperties()->get(self::PROPERTY_SPAM_REASONS, []);
    }

    public function disableAjaxReset(): self
    {
        $this->disableAjaxReset = true;

        return $this;
    }

    public function isAjaxResetDisabled(): bool
    {
        return $this->disableAjaxReset;
    }

    public function markAsSpam(string $type, string $message, ?string $value = null): self
    {
        $bag = $this->getProperties();

        $reasons = $this->getSpamReasons();

        foreach ($reasons as $reason) {
            if ($reason['type'] === $type && $reason['message'] === $message && $reason['value'] === $value) {
                return $this;
            }
        }

        $reasons[] = ['type' => $type, 'message' => $message, 'value' => $value];

        $bag->set(self::PROPERTY_SPAM_REASONS, $reasons);

        return $this;
    }

    public function hasErrors(): bool
    {
        $errorCount = \count($this->getErrors());
        foreach ($this->getLayout()->getFields() as $field) {
            $errorCount += \count($field->getErrors());
        }

        return $errorCount > 0;
    }

    public function getErrorSummary(): array
    {
        if (!$this->getSettings()->getBehavior()->showErrorSummary) {
            return [];
        }

        $summary = [];
        foreach ($this->getFields() as $field) {
            if (!$field->hasErrors() || !$field->canRender()) {
                continue;
            }
            $errors = array_map(static fn ($error) => \is_array($error) ? implode(', ', $error) : (string) $error, $field->getErrors());
            $summary[] = ['id' => $field->getIdAttribute(), 'handle' => $field->getHandle(), 'label' => strip_tags($field->getLabel()) ?: $field->getHandle(), 'errors' => $errors];
        }

        return $summary;
    }

    public function isSubmittedSuccessfully(): bool
    {
        return $this->getSubmissionHandler()->wasFormFlashSubmitted($this);
    }

    public function isValid(): bool
    {
        return $this->valid;
    }

    public function isFinished(): bool
    {
        return $this->finished;
    }

    public function setFinished(bool $value): self
    {
        $this->finished = $value;

        return $this;
    }

    public function isPagePosted(): bool
    {
        return $this->pagePosted;
    }

    public function setPagePosted(bool $pagePosted): self
    {
        $this->pagePosted = $pagePosted;

        return $this;
    }

    public function isNavigatingBack(): bool
    {
        return $this->navigatingBack;
    }

    public function setNavigatingBack(bool $navigatingBack): self
    {
        $this->navigatingBack = $navigatingBack;

        return $this;
    }

    public function isFormPosted(): bool
    {
        return $this->formPosted;
    }

    public function setFormPosted(bool $formPosted): self
    {
        $this->formPosted = $formPosted;

        return $this;
    }

    public function setDuplicate(bool $duplicate): self
    {
        $this->duplicate = $duplicate;

        return $this;
    }

    public function isDuplicate(): bool
    {
        $this->dispatcher()->dispatch(new DuplicateCheckEvent($this));

        return $this->duplicate;
    }

    public function isGraphQLPosted(): bool
    {
        return $this->graphqlPosted;
    }

    public function isHeadlessPosted(): bool
    {
        return $this->headlessPosted;
    }

    public function setHeadlessPosted(bool $headlessPosted): self
    {
        $this->headlessPosted = $headlessPosted;

        if ($headlessPosted) {
            $this->pagePosted = true;
            $this->formPosted = true;
        }

        return $this;
    }

    public function getDateCreated(): Carbon
    {
        return $this->dateCreated;
    }

    public function getDateUpdated(): Carbon
    {
        return $this->dateUpdated;
    }

    public function getCreatedBy(): ?User
    {
        if (!$this->createdByUserId) {
            return null;
        }

        return app(FormUserProvider::class)->getUser($this->createdByUserId);
    }

    public function getUpdatedBy(): ?User
    {
        if (!$this->updatedByUserId) {
            return null;
        }

        return app(FormUserProvider::class)->getUser($this->updatedByUserId);
    }

    public function getDateArchived(): ?Carbon
    {
        return $this->dateArchived;
    }

    #[Ignore]
    public function getSubmission(): ?Submission
    {
        return $this->submission;
    }

    public function setSubmission(Submission $submission): self
    {
        $this->submission = $submission;

        return $this;
    }

    public function setGraphQLPosted(bool $graphqlPosted): self
    {
        $this->graphqlPosted = $graphqlPosted;

        $this->pagePosted = true;
        $this->formPosted = true;

        return $this;
    }

    public function getGraphQLArguments(): array
    {
        return $this->graphqlArguments;
    }

    public function setGraphQLArguments(array $graphqlArguments): self
    {
        $this->graphqlArguments = $graphqlArguments;

        return $this;
    }

    public function handleRequest(Request $request, bool $lookupCall = false): bool
    {
        if ($this->preview) {
            return false;
        }

        $this->createSubmission();

        $method = strtoupper($this->getProperties()->get('method', 'post'));
        if ($method !== $request->getMethod()) {
            return false;
        }

        $event = $this->dispatcher()->dispatch(new BeforeHandleRequestEvent($this, $request, $lookupCall));

        if (!$event->isValid) {
            return false;
        }

        if ($this->isPagePosted()) {
            $this->validate();
        }

        $event = $this->dispatcher()->dispatch(new AfterHandleRequestEvent($this, $request, $lookupCall));

        return $event->isValid;
    }

    /**
     * A method for directly submitting data to the form.
     * Only use this if you need to generate a submission by bypassing security features
     * like CSRF tokens, honeypots, etc., when generating a submission via an API call.
     *
     * This is not a replacement for the submit controller process that front-end users go through.
     */
    public function submit(array $data): void
    {
        if ($this->preview) {
            throw new \LogicException('Preview forms cannot be submitted');
        }

        Freeform::getInstance()->submit->submit($this, $data);
    }

    public function quickLoad(array $payload): void
    {
        $this->getProperties()->merge($payload['properties'] ?? []);
        $this->getAttributes()->merge($payload['attributes'] ?? []);

        $this->createSubmission();

        $this->dispatcher()->dispatch(new QuickLoadEvent($this, $payload));
    }

    public function persistState(): void
    {
        if ($this->preview) {
            return;
        }

        $this->dispatcher()->dispatch(new PersistStateEvent($this));
    }

    public function registerContext(?array $renderProperties = null): void
    {
        $this->setProperties($renderProperties);
        // FormsService can reuse a Form object for multiple placements. Each
        // new rendering gets its own namespace; restored request context keeps
        // the original namespace for validation and multipage responses.
        if ($this->renderContextRegistered) {
            $this->propertyBag->remove(self::PROPERTY_FIELD_ID_PREFIX);
        }
        $this->renderContextRegistered = true;
        $this->getFieldPrefix();

        if ($this->preview) {
            return;
        }

        $this->dispatcher()->dispatch(new RegisterContextEvent($this));
    }

    public function render(?array $renderProperties = null): ?Markup
    {
        $this->setProperties($renderProperties);
        $scheduled = null !== FormSchedule::getStatus($this->getSettings()->getBehavior());
        $limited = !$scheduled && SubmissionLimit::isBuilderEnabled($this) && !$this->isSubmittedSuccessfully() && !$this->isFinished() && $this->isSubmissionLimitReached();
        if ($scheduled || $limited) {
            $message = $scheduled ? $this->getScheduleMessage() : $this->getSubmissionLimitMessage();
            $class = $scheduled ? 'freeform-schedule-message' : 'freeform-submission-limit-message';

            return '' === $message ? null : new Markup(
                '<div class="'.$class.'" role="status">'.nl2br(htmlspecialchars($message, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8')).'</div>',
                'UTF-8'
            );
        }

        $formTemplate = $this->getProperties()->get(
            'formattingTemplate',
            $this->getSettings()->getGeneral()->formattingTemplate
        );

        $successBehavior = $this->getSettings()->getBehavior()->successBehavior;

        if (
            ($this->isSubmittedSuccessfully() || $this->isFinished())
            && BehaviorSettings::SUCCESS_BEHAVIOR_LOAD_SUCCESS_TEMPLATE === $successBehavior
        ) {
            return $this->getFormHandler()->renderSuccessTemplate($this);
        }

        return $this->getFormHandler()->renderFormTemplate($this, $formTemplate);
    }

    public function isAvailable(): bool
    {
        if ($this->preview) {
            return true;
        }

        return null === FormSchedule::getStatus($this->getSettings()->getBehavior())
            && (!SubmissionLimit::isBuilderEnabled($this) || !$this->isSubmissionLimitReached());
    }

    public function isSubmissionLimitReached(): bool
    {
        return !$this->getSubmission()?->id && SubmissionLimit::isReached($this);
    }

    public function getSubmissionLimitCount(): int
    {
        return SubmissionLimit::getCount($this);
    }

    public function getSubmissionLimitMessage(): string
    {
        $behavior = $this->getSettings()->getBehavior();
        $properties = $this->getProperties();
        if (\array_key_exists('submissionLimitMessage', $properties->toArray())) {
            return (string) $properties->get('submissionLimitMessage');
        }
        if (!SubmissionLimit::isBuilderEnabled($this)) {
            return Freeform::t('Submission limit reached');
        }

        return $this->translationProvider->getTranslation($this, 'behavior', 'submissionLimitMessage', Freeform::t($behavior->submissionLimitMessage));
    }

    #[Ignore]
    public function isPreview(): bool
    {
        return $this->preview;
    }

    public function setPreview(): void
    {
        $this->preview = true;
        $this->disableFunctionality(true);
        $this->getProperties()->set(self::HASH_KEY, 'preview-'.bin2hex(random_bytes(16)));
    }

    public function getScheduleMessage(): string
    {
        $behavior = $this->getSettings()->getBehavior();
        $status = FormSchedule::getStatus($behavior);
        if (null === $status) {
            return '';
        }

        $key = FormSchedule::PENDING === $status ? 'schedulePendingMessage' : 'scheduleExpiredMessage';

        return $this->translationProvider->getTranslation($this, 'behavior', $key, $behavior->{$key});
    }

    public function renderTag(?array $renderProperties = null): Markup
    {
        $this->registerContext($renderProperties);

        $output = '';

        $beforeTag = new RenderBeforeOpenTagEvent($this);
        if (!$this->preview) {
            $this->dispatcher()->dispatch($beforeTag);
        }
        $output .= $beforeTag->getChunksAsString();

        $this->dispatcher()->dispatch(new AttachFormAttributesEvent($this));

        $output .= '<form'.$this->getAttributes().$this->getAttributes()->getForm().'>'.\PHP_EOL;

        $afterTag = new RenderAfterOpenTagEvent($this);
        if (!$this->preview) {
            $this->dispatcher()->dispatch($afterTag);
        }
        $output .= $afterTag->getChunksAsString();

        return Template::raw($output);
    }

    public function renderClosingTag(bool $generateTag = true): Markup
    {
        $output = '';

        $beforeTag = $this->dispatcher()->dispatch(new RenderBeforeClosingTagEvent($this, $generateTag));
        $output .= $beforeTag->getChunksAsString();

        $output .= $generateTag ? '</form>' : '';

        $afterTag = $this->dispatcher()->dispatch(new RenderAfterClosingTagEvent($this, $generateTag));
        $output .= $afterTag->getChunksAsString();

        return Template::raw($output);
    }

    public function renderCaptchas(): Markup
    {
        $event = $this->dispatcher()->dispatch(new RenderCaptchasEvent($this));

        return Template::raw($event->getChunksAsString());
    }

    public function getFormHandler(): FormHandlerInterface
    {
        return Freeform::getInstance()->forms;
    }

    public function getSubmissionHandler(): SubmissionHandlerInterface
    {
        return Freeform::getInstance()->submissions;
    }

    public function getFileUploadHandler(): FileUploadHandlerInterface
    {
        return Freeform::getInstance()->files;
    }

    public function isDisabled(): DisabledFunctionality
    {
        $disableSettings = $this->disableFunctionality ?: $this->getProperties()->get(self::DATA_DISABLE);

        $event = $this->dispatcher()->dispatch(new DisableFunctionalityEvent($this, $disableSettings));

        $disableSettings = $event->getSettings();

        if ($this->isMarkedAsSpam()) {
            $disableSettings = true;
        }

        return new DisabledFunctionality($disableSettings);
    }

    public function disableFunctionality(array|bool|null $config = null): self
    {
        $this->disableFunctionality = $config ?? true;

        return $this;
    }

    public function getRelations(): Relations
    {
        return new Relations($this->getProperties()->get(self::DATA_RELATIONS));
    }

    public function setFieldValues(array $values): self
    {
        $event = $this->dispatcher()->dispatch(new SetFieldValuesEvent($this, $values));

        $properties = $this->getProperties();
        $storedValues = $properties->get(self::PROPERTY_STORED_VALUES, []);

        foreach ($event->getValues() as $handle => $value) {
            $field = $this->get($handle);
            if ($field instanceof FieldInterface) {
                $field->setValue($value);
                $storedValues[$handle] = $value;
            }
        }

        $properties->set(self::PROPERTY_STORED_VALUES, $storedValues);

        return $this;
    }

    public function setProperties(?array $properties = null): self
    {
        $event = $this->dispatcher()->dispatch(new SetPropertiesEvent($this, $properties ?? []));

        $this->propertyBag->merge($event->getProperties());

        return $this;
    }

    // TODO: make the hash be a UID instead
    public function getOptInDataTargetField(): ?CheckboxField
    {
        $hash = $this->getSettings()->getGeneral()->optInCheckbox;
        if ($hash) {
            $field = $this->get($hash);

            if ($field instanceof CheckboxField) {
                return $field;
            }
        }

        return null;
    }

    /**
     * If the Opt-In has been selected, returns if it's checked or not
     * If it's disabled, then just returns true.
     */
    public function hasOptInPermission(): bool
    {
        $field = $this->getOptInDataTargetField();
        if ($field) {
            return (bool) $field->getValue();
        }

        return true;
    }

    public function hasFieldBeenSubmitted(AbstractField $field): bool
    {
        $storedValues = $this->getProperties()->get(self::PROPERTY_STORED_VALUES, []);

        return \array_key_exists($field->getHandle(), $storedValues);
    }

    public function reset(): void
    {
        $event = $this->dispatcher()->dispatch(new BeforeResetEvent($this));

        if (!$event->isValid) {
            return;
        }

        $this->dispatcher()->dispatch(new AfterResetEvent($this));
    }

    public function getFieldPrefix(): ?string
    {
        $explicit = $this->propertyBag->get('fieldIdPrefix');
        if (null !== $explicit) {
            return (string) $explicit;
        }

        $prefix = $this->propertyBag->get(self::PROPERTY_FIELD_ID_PREFIX);
        if (!\is_string($prefix) || '' === $prefix) {
            $name = preg_replace('/[^a-zA-Z0-9_-]/', '-', $this->getHandle());
            $prefix = 'freeform-'.($name ?: 'form').'-'.bin2hex(random_bytes(6)).'-';
            $this->propertyBag->set(self::PROPERTY_FIELD_ID_PREFIX, $prefix);
        }

        return $prefix;
    }

    public function isLastPage(): bool
    {
        $currentPageIndex = $this->getProperties()->get(self::PROPERTY_PAGE_INDEX, 0);

        return $currentPageIndex === (\count($this->getPages()) - 1);
    }

    public function toArray(array $fields = [], array $expand = [], $recursive = true): array
    {
        return $this->jsonSerialize();
    }

    // ==========================
    // INTERFACE IMPLEMENTATIONS
    // ==========================
    public function getIterator(): \ArrayIterator
    {
        if (isset($this->layout)) {
            return $this->layout->getPages()->current()->getIterator();
        }

        // This prevents Twig from failing a `is not empty` check
        return new \ArrayIterator([true]);
    }

    public function jsonSerialize(): array
    {
        $settings = $this->getSettings();
        $isMultipart = $this->getLayout()->hasFields(FileUploadInterface::class);

        if (!$isMultipart) {
            $tableFields = $this->getLayout()->getFields(TableField::class);
            foreach ($tableFields as $tableField) {
                if ($tableField->hasFileUploadColumns()) {
                    $isMultipart = true;

                    break;
                }
            }
        }

        $object = [
            'id' => $this->getId(),
            'hash' => $this->getHash(),
            'name' => $this->getName(),
            'handle' => $this->getHandle(),
            'class' => static::class,
            'enctype' => $isMultipart ? 'multipart/form-data' : 'application/x-www-form-urlencoded',
            'properties' => $this->getProperties(),
            'attributes' => $this->getAttributes(),
            'settings' => [
                'behavior' => $settings->getBehavior(),
                'general' => $settings->getGeneral(),
            ],
            'siteId' => $this->getSiteId(),
            'siteUid' => $this->getSiteUid(),
            'siteName' => $this->getSiteName(),
            'siteHandle' => $this->getSiteHandle(),
        ];

        $event = $this->dispatcher()->dispatch(new OutputAsJsonEvent($this, $object));

        return $event->getJsonObject();
    }

    public function normalize(): array
    {
        return $this->jsonSerialize();
    }

    public function getErrorMessage(): string
    {
        return $this->translationProvider->getTranslation(
            $this,
            'behavior',
            'errorMessage',
            $this->getSettings()->getBehavior()->getErrorMessage(),
        );
    }

    public function getSuccessMessage(): string
    {
        return $this->translationProvider->getTranslation(
            $this,
            'behavior',
            'successMessage',
            $this->getSettings()->getBehavior()->getSuccessMessage(),
        );
    }

    public function getProcessingText(): string
    {
        return $this->translationProvider->getTranslation(
            $this,
            'behavior',
            'processingText',
            $this->getSettings()->getBehavior()->getProcessingText(),
        );
    }

    public function valuesFromArray(array $values): void
    {
        foreach ($this->getLayout()->getFields() as $field) {
            if ($field instanceof PersistentValueInterface || !$field->getHandle()) {
                continue;
            }

            if (!isset($values[$field->getHandle()])) {
                continue;
            }

            $field->setValue($values[$field->getHandle()]);
        }
    }

    public function valuesFromSubmission(?Submission $submission): void
    {
        if (!$submission) {
            return;
        }

        $fields = $submission->getFieldCollection();

        foreach ($this->getLayout()->getFields() as $field) {
            if (!$field->getHandle()) {
                continue;
            }

            if (!$fields->has($field)) {
                continue;
            }

            $event = app(FreeformDispatcher::class)->dispatch(
                new TransformFromPostEvent($field, $fields->get($field)->getValue(), fromSubmission: true)
            );

            if (!$event->isValid) {
                continue;
            }

            $field->setValue($event->getValue());
        }
    }

    public function getSiteId(): ?int
    {
        return $this->siteId;
    }

    public function getSiteUid(): ?string
    {
        return $this->siteUid;
    }

    public function getSiteName(): ?string
    {
        return $this->siteName;
    }

    public function getSiteHandle(): ?string
    {
        return $this->siteHandle;
    }

    private function dispatcher(): FreeformDispatcher
    {
        return app(FreeformDispatcher::class);
    }

    private function createSubmission(): void
    {
        $submission = Submission::create($this);
        $event = $this->dispatcher()->dispatch(new CreateSubmissionEvent($this, $submission));

        $this->setSubmission($event->getSubmission());
    }

    private function validate(): void
    {
        $event = $this->dispatcher()->dispatch(new BeforeValidateEvent($this));

        if (!$event->isValid) {
            $this->valid = $event->getValidationOverride();

            return;
        }

        if ($this->isGraphQLPosted() || $this->isHeadlessPosted()) {
            if ($this->isHeadlessPosted()) {
                $currentPageFields = 'submit' === $this->getProperties()->get('headlessIntent')
                    ? iterator_to_array($this->getLayout()->getFields())
                    : iterator_to_array($this->getCurrentPage()->getFields());
            } else {
                $currentPageFields = [];
                foreach ($this->getLayout()->getFields() as $field) {
                    if (!$field->includeInGqlSchema()) {
                        continue;
                    }

                    $currentPageFields[] = $field;
                }
            }
        } else {
            $currentPageFields = $this->getCurrentPage()->getFields();
        }

        $isFormValid = true;
        foreach ($currentPageFields as $field) {
            $field->validate($this);
            if (!$field->isValid()) {
                $isFormValid = false;
            }
        }

        if ($this->hasErrors()) {
            $isFormValid = false;
        }

        $this->valid = $isFormValid;

        $event = $this->dispatcher()->dispatch(new AfterFieldValidationEvent($this));
        if (!$event->isValid) {
            $this->valid = $event->getValidationOverride();
        }

        $event = $this->dispatcher()->dispatch(new AfterValidateEvent($this));

        if (!$event->isValid) {
            $this->valid = $event->getValidationOverride();
        }
    }
}
