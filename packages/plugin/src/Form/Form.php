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
use craft\db\Query;
use craft\elements\User;
use craft\helpers\Template;
use Solspace\Freeform\Attributes\Form\Type;
use Solspace\Freeform\Bundles\Form\FormUserProvider;
use Solspace\Freeform\Bundles\Form\Limiting\FormSchedule;
use Solspace\Freeform\Bundles\Form\Limiting\SubmissionLimit;
use Solspace\Freeform\Bundles\Translations\TranslationProvider;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\Fields\TransformValueEvent;
use Solspace\Freeform\Events\Forms\AttachFormAttributesEvent;
use Solspace\Freeform\Events\Forms\CreateSubmissionEvent;
use Solspace\Freeform\Events\Forms\DisableFunctionalityEvent;
use Solspace\Freeform\Events\Forms\DuplicateCheckEvent;
use Solspace\Freeform\Events\Forms\FormLoadedEvent;
use Solspace\Freeform\Events\Forms\GetCustomPropertyEvent;
use Solspace\Freeform\Events\Forms\HandleRequestEvent;
use Solspace\Freeform\Events\Forms\OutputAsJsonEvent;
use Solspace\Freeform\Events\Forms\PersistStateEvent;
use Solspace\Freeform\Events\Forms\QuickLoadEvent;
use Solspace\Freeform\Events\Forms\RegisterContextEvent;
use Solspace\Freeform\Events\Forms\RenderTagEvent;
use Solspace\Freeform\Events\Forms\ResetEvent;
use Solspace\Freeform\Events\Forms\SetFieldValuesEvent;
use Solspace\Freeform\Events\Forms\SetPropertiesEvent;
use Solspace\Freeform\Events\Forms\ValidationEvent;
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
use Solspace\Freeform\Library\FileUploads\FileUploadHandlerInterface;
use Solspace\Freeform\Library\FormTypes\FormTypeInterface;
use Solspace\Freeform\Library\Helpers\AttributeHelper;
use Solspace\Freeform\Library\Serialization\Normalizers\CustomNormalizerInterface;
use Solspace\Freeform\Library\Templates\FormTwigScope;
use Solspace\Freeform\Records\Form\FormIntegrationRecord;
use Solspace\Freeform\Records\IntegrationRecord;
use Symfony\Component\PropertyAccess\PropertyAccessor;
use Symfony\Component\Serializer\Annotation\Ignore;
use Twig\Markup;
use yii\base\Event;
use yii\web\Request;

abstract class Form implements \Stringable, FormTypeInterface, \IteratorAggregate, CustomNormalizerInterface, \JsonSerializable
{
    public const HASH_KEY = 'hash';
    public const ACTION_KEY = 'freeform-action';
    public const SUBMISSION_FLASH_KEY = 'freeform_submission_flash';

    public const EVENT_GRAPHQL_REQUEST = 'graphql-request';
    public const EVENT_HEADLESS_REQUEST = 'headless-request';
    public const EVENT_FORM_LOADED = 'form-loaded';
    public const EVENT_CHECK_DUPLICATE = 'check-duplicate';
    public const EVENT_ON_STORE_SUBMISSION = 'on-store-submission';
    public const EVENT_REGISTER_CONTEXT = 'register-context';
    public const EVENT_RENDER_BEFORE_OPEN_TAG = 'render-before-opening-tag';
    public const EVENT_RENDER_AFTER_OPEN_TAG = 'render-after-opening-tag';
    public const EVENT_RENDER_BEFORE_CLOSING_TAG = 'render-before-closing-tag';
    public const EVENT_RENDER_AFTER_CLOSING_TAG = 'render-after-closing-tag';
    public const EVENT_RENDER_CAPTCHAS = 'render-captchas';
    public const EVENT_COLLECT_SCRIPTS = 'collect-scripts';
    public const EVENT_OUTPUT_AS_JSON = 'output-as-json';
    public const EVENT_SET_PROPERTIES = 'set-properties';
    public const EVENT_SET_FIELD_VALUES = 'set-field-values';
    public const EVENT_SUBMIT = 'submit';
    public const EVENT_ON_SUBMIT_RESPONSE = 'on-submit-response';
    public const EVENT_AFTER_SUBMIT = 'after-submit';
    public const EVENT_AFTER_SUBMIT_ATTEMPT = 'after-submit-attempt';
    public const EVENT_AFTER_ASYNC_SPAM_VALIDATION = 'after-async-spam-validation';
    public const EVENT_BEFORE_VALIDATE = 'before-validate';
    public const EVENT_AFTER_VALIDATE = 'after-validate';
    public const EVENT_ATTACH_TAG_ATTRIBUTES = 'attach-tag-attributes';
    public const EVENT_BEFORE_HANDLE_REQUEST = 'before-handle-request';
    public const EVENT_AFTER_HANDLE_REQUEST = 'after-handle-request';
    public const EVENT_BEFORE_RESET = 'before-reset-form';
    public const EVENT_AFTER_RESET = 'after-reset-form';
    public const EVENT_PERSIST_STATE = 'persist-state';
    public const EVENT_GENERATE_RETURN_URL = 'generate-return-url';
    public const EVENT_PREPARE_AJAX_RESPONSE_PAYLOAD = 'prepare-ajax-response-payload';
    public const EVENT_CREATE_SUBMISSION = 'create-submission';
    public const EVENT_SEND_NOTIFICATIONS = 'send-notifications';
    public const EVENT_GET_CUSTOM_PROPERTY = 'get-custom-property';
    public const EVENT_QUICK_LOAD = 'quick-load';
    public const EVENT_CONTEXT_RETRIEVAL = 'context-retrieval';
    public const EVENT_DISABLE_FUNCTIONALITY = 'disable-functionality';

    public const PROPERTY_STORED_VALUES = 'storedValues';
    public const PROPERTY_PAGE_INDEX = 'pageIndex';
    public const PROPERTY_PAGE_HISTORY = 'pageHistory';
    public const PROPERTY_SPAM_REASONS = 'spamReasons';
    public const PROPERTY_ASYNC_SPAM_VALIDATED = 'asyncSpamValidated';

    public const RETURN_URI_KEY = 'formReturnUrl';
    public const SOURCE_URL_KEY = 'formSourceUrl';

    public const DATA_DISABLE = 'disable';
    public const DATA_RELATIONS = 'relations';

    protected FormLayout $layout;
    protected FormAttributesCollection $attributes;
    private PropertyBag $propertyBag;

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
    private ?string $advancedTwigReturnUrl = null;
    private string $returnUrlAllowedOrigins;
    private ?string $legacyReturnUrlSource;
    private bool $allowAdvancedSaveRedirectTwig = false;
    private int $legacyTwigScopes = 0;
    private ?int $advancedPostForwardingIntegrationId;

    private ?Carbon $dateArchived;

    private ?Submission $submission = null;

    private ?int $siteId = null;
    private ?string $siteUid = null;
    private ?string $siteName = null;
    private ?string $siteHandle = null;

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
        $behavior = $this->settings->getBehavior();
        $behavior->allowAdvancedReturnUrlTwig = (bool) ($config['allowAdvancedReturnUrlTwig'] ?? false);
        $this->advancedTwigReturnUrl = $behavior->allowAdvancedReturnUrlTwig ? $behavior->returnUrl : null;
        $this->returnUrlAllowedOrigins = $behavior->returnUrlAllowedOrigins = $config['returnUrlAllowedOrigins'] ?? '';
        $this->legacyReturnUrlSource = $config['legacyReturnUrlSource'] ?? null;
        $this->allowAdvancedSaveRedirectTwig = $behavior->allowAdvancedSaveRedirectTwig = (bool) ($config['allowAdvancedSaveRedirectTwig'] ?? false);
        $this->legacyTwigScopes = (int) ($config[FormTwigScope::COLUMN] ?? 0);
        foreach (FormTwigScope::cases() as $scope) {
            $settings->getGeneral()->{$scope->setting()} = $this->allowsLegacyTwig($scope);
        }
        $advancedPostForwarding = $config['advancedPostForwardingIntegrationId'] ?? null;
        $this->advancedPostForwardingIntegrationId = null === $advancedPostForwarding ? null : (int) $advancedPostForwarding;

        $this->dateArchived = $config['dateArchived'] ?? null ? new Carbon($config['dateArchived']) : null;

        $this->propertyBag = new PropertyBag($this);
        $this->attributes = new FormAttributesCollection();
        $this->attributes->merge($settings->getGeneral()->attributes);

        $this->siteId = $config['siteId'] ?? null;
        $this->siteUid = $config['siteUid'] ?? null;
        $this->siteName = $config['siteName'] ?? null;
        $this->siteHandle = $config['siteHandle'] ?? null;

        Event::trigger(self::class, self::EVENT_FORM_LOADED, new FormLoadedEvent($this));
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

        $event = new GetCustomPropertyEvent($this, $name);
        Event::trigger(self::class, self::EVENT_GET_CUSTOM_PROPERTY, $event);

        if ($event->getIsSet()) {
            return $event->getValue();
        }
    }

    public function __isset(string $name): bool
    {
        $event = new GetCustomPropertyEvent($this, $name);
        Event::trigger(self::class, self::EVENT_GET_CUSTOM_PROPERTY, $event);

        return $event->getIsSet();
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
    public function getReturnUrlAllowedOrigins(): string
    {
        return $this->returnUrlAllowedOrigins;
    }

    #[Ignore]
    public function getLegacyReturnUrlSource(): ?string
    {
        return $this->legacyReturnUrlSource;
    }

    #[Ignore]
    public function getAdvancedPostForwardingIntegrationId(): ?int
    {
        return $this->advancedPostForwardingIntegrationId;
    }

    public function allowsAdvancedReturnUrlTwig(string $url): bool
    {
        // Full Twig applies to the Return URL saved in the builder.
        return $this->advancedTwigReturnUrl === $url;
    }

    public function allowsAdvancedSaveRedirectTwig(): bool
    {
        return $this->allowAdvancedSaveRedirectTwig && Freeform::getInstance()->settings->getSettingsModel()->getAdvancedSaveRedirectTwigEnabled();
    }

    public function allowsLegacyTwig(FormTwigScope $scope): bool
    {
        return $scope->isEnabled($this->legacyTwigScopes);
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
            $integrationStateMap[$this->getId()] = (new Query())
                ->select('fi.[[enabled]]')
                ->from(FormIntegrationRecord::TABLE.' fi')
                ->innerJoin(IntegrationRecord::TABLE.' i', 'fi.[[integrationId]] = i.[[id]]')
                ->indexBy('i.handle')
                ->where(['fi.[[formId]]' => $this->getId()])
                ->column()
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
        Event::trigger(self::class, self::EVENT_CHECK_DUPLICATE, new DuplicateCheckEvent($this));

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

        return \Craft::$container->get(FormUserProvider::class)->getUser($this->createdByUserId);
    }

    public function getUpdatedBy(): ?User
    {
        if (!$this->updatedByUserId) {
            return null;
        }

        return \Craft::$container->get(FormUserProvider::class)->getUser($this->updatedByUserId);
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

        $event = new HandleRequestEvent($this, $request, $lookupCall);
        Event::trigger(self::class, self::EVENT_BEFORE_HANDLE_REQUEST, $event);

        if (!$event->isValid) {
            return false;
        }

        if ($this->isPagePosted()) {
            $this->validate();
        }

        $event = new HandleRequestEvent($this, $request, $lookupCall);
        Event::trigger(self::class, self::EVENT_AFTER_HANDLE_REQUEST, $event);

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

        Event::trigger(
            self::class,
            self::EVENT_QUICK_LOAD,
            new QuickLoadEvent($this, $payload)
        );
    }

    public function persistState(): void
    {
        if ($this->preview) {
            return;
        }

        Event::trigger(self::class, self::EVENT_PERSIST_STATE, new PersistStateEvent($this));
    }

    public function registerContext(?array $renderProperties = null): void
    {
        $this->setProperties($renderProperties);

        if ($this->preview) {
            return;
        }

        Event::trigger(self::class, self::EVENT_REGISTER_CONTEXT, new RegisterContextEvent($this));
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

        $beforeTag = new RenderTagEvent($this);
        if (!$this->preview) {
            Event::trigger(self::class, self::EVENT_RENDER_BEFORE_OPEN_TAG, $beforeTag);
        }
        $output .= $beforeTag->getChunksAsString();

        $event = new AttachFormAttributesEvent($this);
        Event::trigger(self::class, self::EVENT_ATTACH_TAG_ATTRIBUTES, $event);

        $output .= '<form'.$this->getAttributes().$this->getAttributes()->getForm().'>'.\PHP_EOL;

        $afterTag = new RenderTagEvent($this);
        if (!$this->preview) {
            Event::trigger(self::class, self::EVENT_RENDER_AFTER_OPEN_TAG, $afterTag);
        }
        $output .= $afterTag->getChunksAsString();

        return Template::raw($output);
    }

    public function renderClosingTag(bool $generateTag = true): Markup
    {
        $output = '';

        $beforeTag = new RenderTagEvent($this, $generateTag);
        Event::trigger(self::class, self::EVENT_RENDER_BEFORE_CLOSING_TAG, $beforeTag);
        $output .= $beforeTag->getChunksAsString();

        $output .= $generateTag ? '</form>' : '';

        $afterTag = new RenderTagEvent($this, $generateTag);
        Event::trigger(self::class, self::EVENT_RENDER_AFTER_CLOSING_TAG, $afterTag);
        $output .= $afterTag->getChunksAsString();

        return Template::raw($output);
    }

    public function renderCaptchas(): Markup
    {
        $event = new RenderTagEvent($this);
        Event::trigger(self::class, self::EVENT_RENDER_CAPTCHAS, $event);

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

        $event = new DisableFunctionalityEvent($this, $disableSettings);
        Event::trigger($this, self::EVENT_DISABLE_FUNCTIONALITY, $event);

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
        $event = new SetFieldValuesEvent($this, $values);
        Event::trigger($this, self::EVENT_SET_FIELD_VALUES, $event);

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
        $event = new SetPropertiesEvent($this, $properties ?? []);
        Event::trigger(
            $this,
            self::EVENT_SET_PROPERTIES,
            $event
        );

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
        $event = new ResetEvent($this);
        Event::trigger(self::class, self::EVENT_BEFORE_RESET, $event);

        if (!$event->isValid) {
            return;
        }

        Event::trigger(self::class, self::EVENT_AFTER_RESET, $event);
    }

    public function getFieldPrefix(): ?string
    {
        return $this->getProperties()->get('fieldIdPrefix');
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

        $event = new OutputAsJsonEvent($this, $object);
        Event::trigger(self::class, self::EVENT_OUTPUT_AS_JSON, $event);

        return $event->getJsonObject();
    }

    public function normalize(): array
    {
        return $this->jsonSerialize();
    }

    /**
     * Legacy alias for older FF versions.
     *
     * @deprecated {@see getAttributes()} instead. Will be removed in FF v6.0
     */
    public function customAttributes(): array
    {
        \Craft::$app->deprecator->log(
            'freeform.form.customAttributes',
            'Freeform\'s `form.customAttributes` have been deprecated. Please use `form.attributes` and `form.properties` instead. Will be removed in Freeform 6.0',
        );

        $attributes = $this->getAttributes();

        return [
            'id' => $this->getId(),
            'class' => $attributes->getForm()->get('class'),
            'method' => $this->getProperties()->get('method', 'post'),
            'action' => $attributes->getForm()->get('action'),
            'status' => '',
            'returnUrl' => '',
            'rowClass' => $attributes->getRow()->get('class'),
            'columnClass' => '',
            'submitClass' => '',
            'inputClass' => '',
            'labelClass' => '',
            'errorClass' => '',
            'instructionsClass' => '',
            'instructionsBelowField' => true,
            'overrideValues' => [],
            'formAttributes' => $attributes->getForm(),
            'inputAttributes' => '',
            'useRequiredAttribute' => true,
        ];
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

            $event = new TransformValueEvent($field, $fields->get($field)->getValue(), fromSubmission: true);
            Event::trigger(FieldInterface::class, FieldInterface::EVENT_TRANSFORM_FROM_POST, $event);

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

    private function createSubmission(): void
    {
        $submission = Submission::create($this);
        $event = new CreateSubmissionEvent($this, $submission);

        Event::trigger(
            self::class,
            self::EVENT_CREATE_SUBMISSION,
            $event,
        );

        $this->setSubmission($event->getSubmission());
    }

    private function validate(): void
    {
        $event = new ValidationEvent($this);
        Event::trigger(self::class, self::EVENT_BEFORE_VALIDATE, $event);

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

        $event = new ValidationEvent($this);
        Event::trigger(self::class, self::EVENT_AFTER_VALIDATE, $event);

        if (!$event->isValid) {
            $this->valid = $event->getValidationOverride();
        }
    }
}
