<?php

namespace Solspace\Freeform\Elements;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use CraftCms\Cms\Asset\Elements\Asset;
use CraftCms\Cms\Edition;
use CraftCms\Cms\Element\Actions\ClientAction;
use CraftCms\Cms\Element\Actions\Restore;
use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Element\Element;
use CraftCms\Cms\Element\Events\ElementActionsResolving;
use CraftCms\Cms\Element\Queries\Contracts\ElementQueryInterface;
use CraftCms\Cms\Support\Facades\Assets;
use CraftCms\Cms\Support\Facades\Elements;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Support\Facades\Users;
use CraftCms\Cms\Support\Html;
use CraftCms\Cms\Support\Query;
use CraftCms\Cms\Support\Str;
use CraftCms\Cms\Support\Url;
use CraftCms\Cms\User\Elements\User;
use CraftCms\Cms\View\TemplateMode;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Solspace\Freeform\Bundles\GraphQL\GqlPermissions;
use Solspace\Freeform\Elements\Actions\DeleteAllSubmissionsAction;
use Solspace\Freeform\Elements\Actions\DeleteSubmissionAction;
use Solspace\Freeform\Elements\Actions\ExportCSVAction;
use Solspace\Freeform\Elements\Actions\Pro\ResendNotificationsAction;
use Solspace\Freeform\Elements\Actions\SetSubmissionStatusAction;
use Solspace\Freeform\Elements\Db\SubmissionQuery;
use Solspace\Freeform\Events\Fields\TransformForStorageEvent;
use Solspace\Freeform\Events\Submissions\ProcessFieldValueEvent;
use Solspace\Freeform\Events\Submissions\ProcessSubmissionEvent;
use Solspace\Freeform\Events\Submissions\RenderTableValueEvent;
use Solspace\Freeform\Events\Submissions\SetSubmissionFieldValueEvent;
use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Fields\Implementations\FileUploadField;
use Solspace\Freeform\Fields\Interfaces\MultiValueInterface;
use Solspace\Freeform\Fields\Interfaces\NoStorageInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Collections\FieldCollection;
use Solspace\Freeform\Library\DataObjects\SpamReason;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Exceptions\FreeformException;
use Solspace\Freeform\Library\Helpers\Cp;
use Solspace\Freeform\Library\Helpers\CryptoHelper;
use Solspace\Freeform\Library\Helpers\HashHelper;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Helpers\SearchHelper;
use Solspace\Freeform\Library\Helpers\SitesHelper;
use Solspace\Freeform\Library\Helpers\StringHelper;
use Solspace\Freeform\Library\Templates\FormTemplateTwig;
use Solspace\Freeform\Models\StatusModel;
use Solspace\Freeform\Records\FormRecord;
use Solspace\Freeform\Records\SpamReasonRecord;
use Solspace\Freeform\Records\StatusRecord;
use Solspace\Freeform\Services\NotesService;
use Solspace\Freeform\Services\SubmissionReplyService;
use Twig\Error\Error as TwigError;

use function CraftCms\Cms\craftAuth;
use function CraftCms\Cms\t;
use function CraftCms\Cms\template;

class Submission extends Element
{
    public const TABLE_STD = 'freeform_submissions';
    public const TABLE = '{{%freeform_submissions}}';
    public const FIELD_COLUMN_PREFIX = 'field_';

    /**
     * @deprecated 6.0.0 Listen for {@see ProcessSubmissionEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_PROCESS_SUBMISSION = 'process-submission';

    /**
     * @deprecated 6.0.0 Listen for {@see ProcessFieldValueEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_PROCESS_FIELD_VALUE = 'process-field-value';

    /**
     * @deprecated 6.0.0 Listen for {@see RenderTableValueEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_RENDER_TABLE_VALUE = 'render-submission-table-field';

    /**
     * @deprecated 6.0.0 Listen for {@see SetSubmissionFieldValueEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_SET_FIELD_VALUE = 'set-field-value';

    public const OPT_IN_DATA_TOKEN_LENGTH = 100;

    private const INCREMENTAL_ID_LOCK = 'freeform-submission-incremental-id';
    private const INCREMENTAL_ID_LOCK_TTL = 120;
    private const INCREMENTAL_ID_LOCK_TIMEOUT = 30;

    public ?int $formId = null;
    public ?int $userId = null;
    public ?int $statusId = null;
    public ?int $incrementalId = null;
    public ?string $token = null;
    public bool $isSpam = false;
    public bool $isHidden = false;
    public bool $replyDismissed = false;
    public bool $hasPurgedReplies = false;
    public ?string $requestId = null;
    public ?string $ip = null;
    public ?string $sourceUrl = null;
    public ?string $idempotencyKey = null;
    public ?string $duplicateCheckIdentity = null;
    public ?string $latestReplySentAt = null;

    private ?FieldCollection $fieldCollection = null;
    private static array $permissionCache = [];
    private static array $deletableTokens = [];
    private static ?Lock $incrementalIdLock = null;
    private array $indexedAttributeCache = [];
    private array $loadedFieldValueMap = [];
    private ?array $fieldHandlesToSave = null;

    /** @var SpamReason[] */
    private ?array $spamReasons = null;

    public function __construct($config = [])
    {
        $this->formId = $config['formId'] ?? null;
        $fieldValues = [];
        foreach ($config as $name => $value) {
            if (preg_match('/^form_\d+__[a-z\d\-_]+_\d+$/i', $name)) {
                $fieldValues[$name] = $value;
                unset($config[$name]);
            }
        }

        parent::__construct($config);

        // Craft 6 keeps unknown constructor attributes in its model data bag,
        // bypassing the setter that loads Freeform's per-form field columns.
        foreach ($fieldValues as $name => $value) {
            $this->__set($name, $value);
        }
    }

    public function __get($name): mixed
    {
        if (empty($name)) {
            return null;
        }

        $gettingByFieldMarker = false;
        if (preg_match('/^field:(\d+)$/', $name, $matches)) {
            $gettingByFieldMarker = true;
            $name = (int) $matches[1];
        }

        if (method_exists($this, 'get'.$name)) {
            return $this->{'get'.$name}();
        }

        try {
            return $this->getFieldCollection()->get($name);
        } catch (\Exception) {
            if ($gettingByFieldMarker) {
                return null;
            }
        }

        return parent::__get($name);
    }

    public function __set($name, $value): void
    {
        if (preg_match('/^form_(\d+)__([a-z\d\-_]+)_(\d+)$/i', $name, $matches)) {
            $formId = (int) $matches[1];
            $id = (int) $matches[3];

            if ($formId !== (int) $this->formId) {
                return;
            }

            try {
                $field = $this->getFieldCollection()->get($id);

                if ($field instanceof MultiValueInterface && \is_string($value)) {
                    $value = json_decode($value, true);
                }

                $event = app(FreeformDispatcher::class)->dispatch(
                    new SetSubmissionFieldValueEvent($field, $this, $value)
                );

                $field->setValue($event->getValue());
                $this->markFieldValueAsLoaded($field);

                return;
            } catch (FreeformException) {
            }
        }

        parent::__set($name, $value);
    }

    public function __isset($name): bool
    {
        if ($this->getFieldCollection()->has($name)) {
            return true;
        }

        return parent::__isset($name);
    }

    public static function generateTitle(self $submission, Form $form): string
    {
        $generalSettings = $form->getSettings()->getGeneral();
        $fields = $form->getLayout()->getFields()->getStorableFields();

        $data = [];
        foreach ($fields as $field) {
            $handle = $field->getHandle();
            $data[$handle] = null;

            if (!$form->hasFieldBeenSubmitted($field)) {
                continue;
            }

            if ($field instanceof FileUploadField && $submission->id && empty($field->getValue())) {
                continue;
            }

            $data[$handle] = $field->getValue();
        }

        try {
            return FormTemplateTwig::render($generalSettings->submissionTitle, array_merge($data, [
                'dateCreated' => $submission->dateCreated,
                'form' => $form,
            ]));
        } catch (TwigError $exception) {
            Log::warning('Unable to render the Freeform submission title: '.$exception->getRawMessage());

            return $form->getName();
        }
    }

    public static function find(): SubmissionQuery
    {
        return (new SubmissionQuery(self::class))->isSpam(false);
    }

    public static function gqlTypeNameByContext(mixed $context): string
    {
        return $context->handle.'_Submission';
    }

    public static function gqlScopesByContext(mixed $context): array
    {
        $uid = $context instanceof Form ? $context->getUid() : $context->uid;

        return [GqlPermissions::CATEGORY_SUBMISSIONS.'.'.$uid];
    }

    public static function gqlMutationNameByContext(mixed $context): string
    {
        return 'save_'.self::gqlTypeNameByContext($context);
    }

    public static function displayName(): string
    {
        return Freeform::t('Submission');
    }

    public static function lowerDisplayName(): string
    {
        return Freeform::t('submission');
    }

    public static function pluralDisplayName(): string
    {
        return Freeform::t('Submissions');
    }

    public static function pluralLowerDisplayName(): string
    {
        return Freeform::t('submissions');
    }

    public static function refHandle(): ?string
    {
        return 'submission';
    }

    public static function hasContent(): bool
    {
        return true;
    }

    public static function hasTitles(): bool
    {
        return true;
    }

    public static function isLocalized(): bool
    {
        return SitesHelper::isEnabled();
    }

    public static function hasStatuses(): bool
    {
        return true;
    }

    public static function statuses(): array
    {
        $statuses = [];

        foreach (Freeform::getInstance()->statuses->getAllStatuses() as $status) {
            $statuses[$status->handle] = [
                'label' => $status->name,
                'color' => $status->getIndicatorFill(),
            ];
        }

        return $statuses;
    }

    public static function create(Form|FormRecord|int $form): self
    {
        $siteId = null;

        if ($form instanceof Form) {
            $formId = $form->getId();
            $siteId = $form->getSiteId();
        } elseif ($form instanceof FormRecord) {
            $formId = $form->id;
        } else {
            $formId = (int) $form;
        }

        $submission = new static([
            'formId' => $formId,
            'siteId' => $siteId,
        ]);
        $submission->generateToken();
        $submission->userId = craftAuth()->id() ?: null;

        return $submission;
    }

    public static function getContentTableName(Form $form): string
    {
        return self::generateContentTableName($form->getId(), $form->getHandle());
    }

    /**
     * The content table's name without Craft's `{{%…}}` table-prefix token, as expected by `DB::table()`
     * (Laravel applies the connection's table prefix itself).
     */
    public static function getContentTableNameStd(Form $form): string
    {
        return self::stripTablePrefixToken(self::getContentTableName($form));
    }

    public static function stripTablePrefixToken(string $table): string
    {
        return preg_replace('/^\{\{%?(.+)\}\}$/', '$1', $table);
    }

    public static function generateContentTableName(int $id, string $handle): string
    {
        $prefix = (string) DB::getTablePrefix();
        $prefixLength = \strlen($prefix);

        $maxHandleSize = 36 - $prefixLength;

        // DO NOT use StringHelper::toSnakeCase()
        // Its behavior changed in Craft 5.9 (Stringy to Laravel Str::snake) and no longer replaces hyphens with underscores.
        $handle = preg_replace('/([a-z\d])([A-Z])/', '$1_$2', $handle); // camelCase
        $handle = preg_replace('/[^a-z0-9]+/i', '_', $handle);          // non-alphanumeric
        $handle = strtolower($handle);
        $handle = trim($handle, '_');
        $handle = StringHelper::truncate($handle, $maxHandleSize, '');
        $handle = trim($handle, '-_');

        return "{{%freeform_submissions_{$handle}_{$id}}}";
    }

    public static function generateFieldColumnName(int $id, string $handle): string
    {
        if (empty($handle)) {
            $handle = HashHelper::sha1($id, 10);
        }

        $handle = StringHelper::toKebabCase($handle, '_');
        $handle = StringHelper::truncate($handle, 50, '');
        $handle = trim($handle, '-_');

        return $handle.'_'.$id;
    }

    public static function getFieldColumnName(FieldInterface $field): string
    {
        return self::generateFieldColumnName($field->getId(), $field->getHandle());
    }

    /**
     * @return SpamReason[]
     */
    public function getSpamReasons(): array
    {
        if (null === $this->spamReasons) {
            $data = DB::table(SpamReasonRecord::TABLE_STD)
                ->select(['reasonType', 'reasonMessage', 'reasonValue'])
                ->where('submissionId', $this->id)
                ->get()
            ;

            $reasons = [];
            foreach ($data as $item) {
                $reasons[] = new SpamReason($item->reasonType, $item->reasonMessage, $item->reasonValue);
            }

            $this->spamReasons = $reasons;
        }

        return $this->spamReasons;
    }

    public function addIndexedAttribute(string $attribute): void
    {
        $this->indexedAttributeCache[$attribute] = true;
    }

    public function hasIndexedAttribute(string $attribute): bool
    {
        return \array_key_exists($attribute, $this->indexedAttributeCache);
    }

    public function getAuthor(): ?User
    {
        return $this->getUser();
    }

    public function getUser(): ?User
    {
        return $this->userId ? Users::getUserById($this->userId) : null;
    }

    public function getStatus(): string
    {
        return $this->getStatusModel()->handle;
    }

    public function getStatusModel(): StatusModel
    {
        $status = Freeform::getInstance()->statuses->getStatusById($this->statusId);

        if ($status) {
            return $status;
        }

        return Freeform::getInstance()->statuses->getStatusById(
            Freeform::getInstance()->statuses->getDefaultStatusId()
        );
    }

    public function getSubmissionDate(): \DateTime
    {
        return $this->dateCreated;
    }

    /**
     * @return null|Asset[]
     */
    public function getAssets(string $fieldHandle): ?array
    {
        $field = $this->{$fieldHandle};
        $value = $field->getValue();

        if (!\is_array($value)) {
            $value = [$value];
        }

        $assets = [];
        foreach ($value as $assetId) {
            if ((int) $assetId > 0) {
                $assets[] = Assets::getAssetById((int) $assetId);
            }
        }

        return $assets;
    }

    public function getFormFieldValue(FieldInterface $field): mixed
    {
        return $this->fieldCollection?->get($field)?->getValue();
    }

    public function getFormFieldValues(): array
    {
        $values = [];
        foreach ($this as $field) {
            if (!$field->getHandle()) {
                continue;
            }

            $values[$field->getHandle()] = $field->getValue();
        }

        return $values;
    }

    public function setFormFieldValues(array $values, bool $override = true): self
    {
        foreach ($this as $field) {
            $value = null;
            if (isset($values[$field->getHandle()])) {
                $value = $values[$field->getHandle()];
            }

            if (!$override && null === $value) {
                continue;
            }

            $field->setValue($value);
        }

        return $this;
    }

    /**
     * Save selected field values even when the submission was only partially loaded.
     *
     * @param string[] $handles
     */
    public function saveFormFields(array $handles): bool
    {
        $previousHandles = $this->fieldHandlesToSave;
        $this->fieldHandlesToSave = array_fill_keys($handles, true);

        try {
            return Elements::saveElement($this, false, false, false);
        } finally {
            $this->fieldHandlesToSave = $previousHandles;
        }
    }

    public function getForm(): ?Form
    {
        if (!$this->formId) {
            return null;
        }

        $formService = Freeform::getInstance()->forms;
        $site = $this->siteId ? Sites::getSiteById($this->siteId) : null;

        $form = $formService->getFormById((int) $this->formId, $site?->handle);
        if ($form) {
            return $form;
        }

        return $formService->getFormById((int) $this->formId);
    }

    public function getIsEditable(): bool
    {
        if (!isset(self::$permissionCache[$this->formId])) {
            if (PermissionHelper::checkPermission(Freeform::PERMISSION_SUBMISSIONS_MANAGE)) {
                self::$permissionCache[$this->formId] = true;
            } else {
                self::$permissionCache[$this->formId] = PermissionHelper::checkPermission(
                    PermissionHelper::prepareNestedPermission(
                        Freeform::PERMISSION_SUBMISSIONS_MANAGE,
                        $this->formId
                    )
                );
            }
        }

        return self::$permissionCache[$this->formId];
    }

    public function canSave(User $user): bool
    {
        return $this->getIsEditable();
    }

    public function canView(User $user): bool
    {
        foreach ([Freeform::PERMISSION_SUBMISSIONS_READ, Freeform::PERMISSION_SUBMISSIONS_MANAGE] as $permission) {
            if ($user->can($permission) || ($this->formId && $user->can(PermissionHelper::prepareNestedPermission($permission, $this->formId)))) {
                return true;
            }
        }

        return false;
    }

    public function getCpEditUrl(): ?string
    {
        return $this->getIsEditable() ? Url::cpUrl('freeform/submissions/'.$this->id) : false;
    }

    public function afterSave(bool $isNew): void
    {
        $insertData = [
            'userId' => $this->userId ?: null,
            'formId' => $this->formId,
            'statusId' => $this->statusId,
            'incrementalId' => $this->incrementalId,
            'token' => $this->token,
            'ip' => $this->ip,
            'isSpam' => $this->isSpam,
            'isHidden' => $this->isHidden,
            'requestId' => $this->requestId,
            'idempotencyKey' => $this->idempotencyKey,
            'duplicateCheckIdentity' => $this->duplicateCheckIdentity,
            'sourceUrl' => $this->sourceUrl,
        ];

        $contentData = [];
        $saveAllFields = $isNew || (null === $this->fieldHandlesToSave && $this->hasLoadedAllStorableFieldValues());
        if ($saveAllFields || $this->fieldHandlesToSave) {
            foreach ($this as $field) {
                if ($field instanceof NoStorageInterface || (!$saveAllFields && !isset($this->fieldHandlesToSave[$field->getHandle()]))) {
                    continue;
                }

                $event = app(FreeformDispatcher::class)->dispatch(
                    new TransformForStorageEvent($field, $field->getValue())
                );

                $value = $event->getValue();

                if (\is_array($value)) {
                    $value = json_encode($value);
                }

                if (\PHP_VERSION_ID >= 50400 && null !== $value) {
                    $value = Str::emojiToShortcodes($value);
                }

                $event = app(FreeformDispatcher::class)->dispatch(
                    new ProcessFieldValueEvent($field, $value)
                );

                $contentData[self::getFieldColumnName($field)] = $event->getValue();
            }
        }

        $contentTable = self::getContentTableNameStd($this->getForm());
        if (null === $insertData['incrementalId']) {
            $this->lockIncrementalId();
            $insertData['incrementalId'] = $this->getNewIncrementalId();
        }

        if ($isNew) {
            // Match the shared lock used by the submission FK, but recheck availability
            // in case the form was moved to merge trash after this request loaded it.
            $form = DB::table(FormRecord::TABLE_STD)->where('id', $this->formId);
            if (Schema::hasColumn(FormRecord::TABLE_STD, 'dateTrashed')) {
                $form->whereNull('dateTrashed');
            }
            if (!$form->sharedLock()->value('id')) {
                throw new FreeformException(Freeform::t('This form is no longer available.'));
            }
            $contentData['id'] = $this->id;
            $insertData['id'] = $this->id;
            $insertData['sourceUrl'] = $this->sourceUrl;
            $insertData['dateCreated'] = Query::prepareDateForDb($this->dateCreated);
            $insertData['dateUpdated'] = Query::prepareDateForDb($this->dateUpdated);

            DB::table(self::TABLE_STD)->insert($insertData);
            DB::table($contentTable)->insert($contentData);
        } else {
            if (!empty($insertData)) {
                DB::table(self::TABLE_STD)->where('id', $this->id)->update($insertData);
            }

            if (!empty($contentData)) {
                DB::table($contentTable)->where('id', $this->id)->update($contentData);
            }

            $notesService = $this->getNotesService();
            $notesService->saveNote($this->id);
        }

        parent::afterSave($isNew);
    }

    public function enableDeletingByToken(): void
    {
        self::$deletableTokens[] = $this->token;
    }

    public function beforeDelete(): bool
    {
        if (\in_array($this->token, self::$deletableTokens, true)) {
            return true;
        }

        $canModifyAll = PermissionHelper::checkPermission(Freeform::PERMISSION_SUBMISSIONS_MANAGE);
        if ($canModifyAll) {
            return true;
        }

        return PermissionHelper::checkPermission(
            PermissionHelper::prepareNestedPermission(
                Freeform::PERMISSION_SUBMISSIONS_MANAGE,
                $this->formId
            )
        );
    }

    public function toArray(array $fields = [], array $expand = [], $recursive = true): array
    {
        $fields = parent::toArray($fields, $expand, $recursive);

        foreach ($this as $field) {
            $handle = $field->getHandle();
            $fields[$handle] = $this->{$handle};
        }

        return $fields;
    }

    public function getIterator(): \ArrayIterator
    {
        return $this->getFieldCollection()->getIterator();
    }

    public static function sortOptions(): array
    {
        $options = parent::sortOptions();
        foreach (['status' => StatusRecord::TABLE_STD.'.name', 'form' => FormRecord::TABLE_STD.'.name'] as $attribute => $column) {
            if (isset($options[$attribute]) && \is_string($options[$attribute])) {
                $options[$attribute] = [
                    'label' => $options[$attribute],
                    'attribute' => $attribute,
                    'orderBy' => $column,
                ];
            }
        }

        return ['title' => Freeform::t('Submission'), ...$options];
    }

    public function getCurrentRevision(): ?ElementInterface
    {
        return null;
    }

    public static function actions(string $source): array
    {
        $actions = static::defineActions($source);

        // Give plugins a chance to modify them (legacy `EVENT_REGISTER_ACTIONS` listeners are bridged by the adapter)
        event($event = new ElementActionsResolving(
            elementType: static::class,
            source: $source,
            actions: $actions,
        ));

        return $event->actions;
    }

    public function getFieldCollection(): FieldCollection
    {
        if (null === $this->fieldCollection && $this->getForm()) {
            $this->fieldCollection = $this->getForm()->getLayout()->getFields()->cloneCollection();
        }

        return $this->fieldCollection;
    }

    protected static function defineSources(?string $context = null): array
    {
        static $sources;

        if (null === $sources) {
            $site = SitesHelper::getCurrentCpSite();

            $formsService = Freeform::getInstance()->forms;
            $forms = $formsService->getAllForms(sites: $site?->handle);

            $allowedFormIds = Freeform::getInstance()->forms->getAllowedReadFormIds();

            $items = [
                [
                    'key' => '*',
                    'label' => Freeform::t('All Submissions'),
                    'criteria' => ['formId' => $allowedFormIds],
                ],
                ['heading' => Freeform::t('Forms')],
            ];

            foreach ($forms as $form) {
                if (!\in_array($form->getId(), $allowedFormIds)) {
                    continue;
                }

                $items[] = [
                    'key' => 'form:'.$form->getId(),
                    'label' => $form->getName(),
                    'data' => [
                        'handle' => $form->getHandle(),
                    ],
                    'criteria' => [
                        'formId' => $form->getId(),
                    ],
                ];
            }

            $sources = $items;
        }

        return $sources;
    }

    protected static function defineTableAttributes(): array
    {
        static $attributes;

        if (null === $attributes) {
            $titles = [
                'userId' => ['label' => t('Author')],
                'status' => ['label' => t('Status')],
                'replyStatus' => ['label' => Freeform::t('Replied')],
                'form' => ['label' => Freeform::t('Form')],
                'dateCreated' => ['label' => t('Date Created')],
                'id' => ['label' => Freeform::t('ID')],
                'incrementalId' => ['label' => Freeform::t('Freeform ID')],
                'sourceUrl' => ['label' => Freeform::t('Source URL')],
                'ip' => ['label' => Freeform::t('IP Address')],
                'spamReasons' => ['label' => Freeform::t('Spam Reasons')],
            ];

            // Hide Author from Craft Personal/Client
            if (Edition::get()->value < Edition::Pro->value) {
                unset($titles['userId']);
            }

            $attributes = $titles;
        }

        return static::supportsReplyStatusColumn() ? $attributes : array_diff_key($attributes, ['replyStatus' => true]);
    }

    protected static function defineDefaultTableAttributes(string $source): array
    {
        return [
            'id',
            'title',
            'status',
            ...(static::supportsReplyStatusColumn() ? ['replyStatus'] : []),
            'dateCreated',
            'form',
            'sourceUrl',
        ];
    }

    protected static function supportsReplyStatusColumn(): bool
    {
        return Freeform::getInstance()->isPro();
    }

    #[\Override]
    protected static function prepElementQueryForTableAttribute(ElementQueryInterface $elementQuery, string $attribute): void
    {
        parent::prepElementQueryForTableAttribute($elementQuery, $attribute);

        if ('replyStatus' === $attribute && $elementQuery instanceof SubmissionQuery && static::supportsReplyStatusColumn()) {
            $elementQuery->withReplyStatus();
        }
    }

    protected static function defineSearchableAttributes(): array
    {
        $searchable = parent::defineSearchableAttributes();

        $forms = Freeform::getInstance()->forms->getAllForms();

        foreach ($forms as $form) {
            $layout = $form->getLayout();

            /** @var FieldInterface $field */
            foreach ($layout->getFields() as $field) {
                $searchable[] = SearchHelper::maybeTruncateHandle($field->getHandle());
            }
        }

        return array_unique($searchable);
    }

    protected static function defineActions(?string $source = null): array
    {
        if ('*' === $source) {
            $message = Freeform::t('Are you sure you want to delete all submissions?');
        } else {
            $message = Freeform::t('Are you sure you want to delete all submissions for this form?');
        }

        // Actions are returned as configs; the native element index creates them with the element type.
        $actions = [
            [
                'type' => DeleteSubmissionAction::class,
                'confirmationMessage' => Freeform::t('Are you sure you want to delete the selected submissions?'),
                'successMessage' => Freeform::t('Submissions deleted.'),
            ],
            [
                'type' => DeleteAllSubmissionsAction::class,
                'confirmationMessage' => $message,
                'successMessage' => Freeform::t('Submissions deleted.'),
            ],
            ['type' => SetSubmissionStatusAction::class],
        ];

        if (PermissionHelper::checkPermission(Freeform::PERMISSION_ACCESS_QUICK_EXPORT)) {
            $actions[] = ['type' => ExportCSVAction::class];
        }

        if (Freeform::getInstance()->isPro()) {
            $actions[] = ['type' => ResendNotificationsAction::class];
            $actions[] = new ClientAction(
                key: 'freeform:send-notifications',
                label: Freeform::t('Send Notifications...'),
                event: 'freeform:send-notifications',
            );
        }

        // Native Restore defaults its messages from the pluralized display names ("Submissions restored." …).
        $actions[] = ['type' => Restore::class];

        return $actions;
    }

    protected function searchKeywords(string $attribute): string
    {
        // If this was likely truncated, find all the keywords that would end up here
        if (25 === StringHelper::length($attribute)) {
            // In case multiple fields truncate to same prefix, concatenate all of that
            $return = [];

            foreach ($this->getFieldCollection() as $field) {
                $handle = $field->getHandle();
                if (StringHelper::length($handle) >= 25 && StringHelper::startsWith($handle, $attribute)) {
                    $return[] = $field->getValueAsString();
                }
            }

            return implode(' ', $return);
        }

        if ($field = $this->getFieldCollection()->get($attribute)) {
            return $field->getValueAsString();
        }

        return parent::searchKeywords($attribute);
    }

    protected function attributeHtml(string $attribute): string
    {
        if ('replyStatus' === $attribute) {
            if (!Freeform::getInstance()->isPro() || !Sites::getEditableSiteIds()->containsStrict($this->siteId)) {
                return '';
            }

            $replies = app(SubmissionReplyService::class);
            $expectsReplies = $replies->expectsReplies();
            $replyState = $replies->getReplyState($this, (bool) $this->latestReplySentAt);
            $replyUrl = null;
            if ('pending' === $replyState) {
                if (!$replies->canSend() || !$replies->canView($this) || !$replies->getRecipients($this)) {
                    return '';
                }

                $editUrl = $this->getCpEditUrl();
                if ($editUrl) {
                    $replyUrl = Url::urlWithParams($editUrl, ['composeReply' => 1]).'#freeform-submission-replies';
                } elseif (!$expectsReplies) {
                    return '';
                }
            }

            return template('freeform/submissions/_replied', [
                'replyState' => $replyState,
                'expectsReplies' => $expectsReplies,
                'replyUrl' => $replyUrl,
            ], TemplateMode::Cp);
        }

        if ('dateCreated' === $attribute && $this->dateCreated) {
            return $this->dateCreatedAttributeHtml();
        }

        if ('status' === $attribute) {
            return $this->statusAttributeHtml(Cp::componentStatusLabelHtml($this) ?? '');
        }

        if ('userId' === $attribute) {
            $user = $this->getAuthor();

            return $user ? Cp::elementHtml($user) : '';
        }

        if ('spamReasons' === $attribute) {
            $spamReasons = $this->getSpamReasons();
            if (empty($spamReasons)) {
                return '';
            }

            $reasons = [];
            foreach ($spamReasons as $reason) {
                $reasons[] = $reason->getType();
            }

            $translatedReasons = [];
            $reasons = array_unique($reasons);
            $reasons = array_filter($reasons);
            foreach ($reasons as $reason) {
                $translatedReasons[] = Freeform::t($reason);
            }

            return StringHelper::implodeRecursively(', ', $translatedReasons);
        }

        $value = $this->{$attribute};

        if (\is_array($value)) {
            return Html::decode(StringHelper::implodeRecursively(', ', $value));
        }

        if ($value instanceof FieldInterface) {
            $event = app(FreeformDispatcher::class)->dispatch(
                new RenderTableValueEvent($value, $this)
            );

            if (null !== $event->getOutput()) {
                return $event->getOutput();
            }

            return Html::encode($value);
        }

        return parent::attributeHtml($attribute);
    }

    protected function getNotesService(): NotesService
    {
        return Freeform::getInstance()->notes;
    }

    private function dateCreatedAttributeHtml(): string
    {
        $timezone = date_default_timezone_get();
        $locale = app()->getLocale();
        $date = CarbonImmutable::instance($this->dateCreated)->setTimezone($timezone)->locale($locale);
        $now = CarbonImmutable::now($timezone);
        $days = (int) $date->startOfDay()->diffInDays($now->startOfDay());

        $label = match (true) {
            $date > $now || $days >= 7 => $date->isoFormat('L'),
            0 === $days && $date->diffInSeconds($now) < 60 => t('Just now'),
            0 === $days => $date->diffForHumans($now, CarbonInterface::DIFF_RELATIVE_TO_NOW),
            1 === $days => t('Yesterday'),
            default => $now->subDays($days)->locale($locale)->diffForHumans($now, CarbonInterface::DIFF_RELATIVE_TO_NOW),
        };

        $formattedTimestamp = $date->isoFormat('lll');
        $tooltip = Html::tag('craft-tooltip', '', [
            'trigger' => '.ff-submission-created-at',
            'text' => $formattedTimestamp,
            'placement' => 'top',
            'delay' => 250,
        ]);

        return Html::tag('time', Html::encode($label).$tooltip, [
            'class' => 'ff-submission-created-at',
            'datetime' => $date->format(\DATE_ATOM),
            'tabindex' => 0,
            'aria' => ['description' => $formattedTimestamp],
        ]);
    }

    private function statusAttributeHtml(string $label): string
    {
        if ($this->isHidden || $this->trashed || !$this->getIsEditable()) {
            return $label;
        }

        return Html::tag('span', $label, [
            'data' => [
                'freeform-submission-status' => true,
                'submission-id' => $this->id,
                'status-id' => $this->statusId,
            ],
        ]);
    }

    private function generateToken(): void
    {
        $this->token = CryptoHelper::getUniqueToken(self::OPT_IN_DATA_TOKEN_LENGTH);
    }

    private function hasLoadedAllStorableFieldValues(): bool
    {
        foreach ($this->getFieldCollection() as $field) {
            if ($field instanceof NoStorageInterface) {
                continue;
            }

            $key = $this->getLoadedFieldValueKey($field);
            if (null === $key || !isset($this->loadedFieldValueMap[$key])) {
                return false;
            }
        }

        return true;
    }

    private function markFieldValueAsLoaded(FieldInterface $field): void
    {
        $key = $this->getLoadedFieldValueKey($field);
        if (null !== $key) {
            $this->loadedFieldValueMap[$key] = true;
        }
    }

    private function getLoadedFieldValueKey(FieldInterface $field): ?string
    {
        $id = $field->getId();
        if (null !== $id) {
            return (string) $id;
        }

        $handle = $field->getHandle();

        return $handle ?: null;
    }

    private function lockIncrementalId(): void
    {
        // Multiple elements can be saved within the same outer transaction.
        if (null !== self::$incrementalIdLock) {
            return;
        }

        $connection = DB::connection();
        $transaction = app('db.transactions')->getPendingTransactions()->first(
            static fn ($transaction) => $transaction->connection === $connection->getName() && 1 === $transaction->level
        );
        if (null === $transaction) {
            throw new FreeformException('Submission incremental ID allocation requires an active transaction.');
        }

        // The TTL only guards against a crashed process; the lock is released with the transaction.
        $lock = Cache::lock(self::INCREMENTAL_ID_LOCK, self::INCREMENTAL_ID_LOCK_TTL);

        try {
            $lock->block(self::INCREMENTAL_ID_LOCK_TIMEOUT);
        } catch (LockTimeoutException) {
            throw new FreeformException('Could not acquire the submission incremental ID lock.');
        }

        self::$incrementalIdLock = $lock;

        // afterSave() runs before Craft commits its element-save transaction.
        // Releasing here would let another request allocate an uncommitted ID.
        // Register on Laravel's root transaction: Craft 6 saves elements through
        // native transactions, which do not emit the Yii adapter's DB events.
        $release = static function () use ($lock): void {
            self::$incrementalIdLock = null;
            $lock->release();
        };
        $transaction->addCallback($release);
        $transaction->addCallbackForRollback($release);
    }

    private function getNewIncrementalId(): int
    {
        // A locking read always hits the primary connection and sees the latest committed ID
        // even when MySQL's outer transaction established a repeatable-read snapshot before the lock.
        $maxIncrementalId = DB::table(self::TABLE_STD)
            ->lockForUpdate()
            ->orderByDesc('incrementalId')
            ->limit(1)
            ->value('incrementalId')
        ;

        return (int) $maxIncrementalId + 1;
    }
}
