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

namespace Solspace\Freeform\Services;

use craft\base\Event;
use craft\db\Query;
use craft\db\Table;
use craft\helpers\App;
use craft\helpers\Template;
use craft\web\View;
use Solspace\Freeform\Bundles\Attributes\Property\PropertyProvider;
use Solspace\Freeform\Bundles\Permissions\FormPermissionCleanup;
use Solspace\Freeform\Bundles\Translations\TranslationProvider;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\Forms\CollectScriptsEvent;
use Solspace\Freeform\Events\Forms\DeleteEvent;
use Solspace\Freeform\Events\Forms\RenderTagEvent;
use Solspace\Freeform\Events\Forms\ReturnUrlEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Form\Settings\Settings as FormSettings;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Cache\Memo;
use Solspace\Freeform\Library\Database\FormHandlerInterface;
use Solspace\Freeform\Library\Exceptions\FormExceptions\InvalidFormTypeException;
use Solspace\Freeform\Library\Exceptions\FreeformException;
use Solspace\Freeform\Library\Helpers\JsonHelper;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Helpers\PreviewState;
use Solspace\Freeform\Library\Helpers\StringHelper;
use Solspace\Freeform\Library\Security\ReturnUrlPolicy;
use Solspace\Freeform\Library\Templates\BasicTwig;
use Solspace\Freeform\Library\Templates\FormTemplateTwig;
use Solspace\Freeform\Records\Form\FormSiteRecord;
use Solspace\Freeform\Records\FormRecord;
use Symfony\Component\PropertyAccess\PropertyAccessor;
use Twig\Error\Error as TwigError;
use Twig\Markup;
use yii\base\Exception;
use yii\base\InvalidConfigException;

class FormsService extends BaseService implements FormHandlerInterface
{
    private const FALLBACK_TEMPLATE = 'flexbox/index.twig';

    private const RESOLVED_FORM_ORDER_COLUMNS = [
        'forms.id',
        'forms.uid',
        'forms.type',
        'forms.name',
        'forms.handle',
        'forms.order',
        'forms.metadata',
        'forms.allowAdvancedReturnUrlTwig',
        'forms.allowAdvancedSaveRedirectTwig',
        'forms.spamBlockCount',
        'forms.createdByUserId',
        'forms.dateCreated',
        'forms.updatedByUserId',
        'forms.dateUpdated',
        'forms.dateArchived',
        'sites.id',
        'sites.uid',
        'sites.handle',
        'sites.name',
        'sites.sortOrder',
    ];

    private const CACHE_PREFIX_BY_ID = 'by-id';
    private const CACHE_PREFIX_BY_HANDLE = 'by-handle';
    private const CACHE_PREFIX_ALL_FORMS = 'all-forms';
    private const CACHE_PREFIX_ALL_NON_ARCHIVED = 'all-non-archived-forms';
    private const CACHE_PREFIX_SPAM_COUNTS = 'spam-counts';

    private Memo $cache;

    public function __construct(
        ?array $config,
        private PropertyProvider $propertyProvider,
        private TranslationProvider $translationProvider,
    ) {
        parent::__construct($config);

        $this->cache = new Memo();
    }

    /**
     * @return Form[]
     */
    public function getAllForms(bool $orderByName = false, array|string|null $sites = null): array
    {
        return $this->loadAllForms(
            self::CACHE_PREFIX_ALL_FORMS,
            $orderByName,
            $sites,
        );
    }

    public function getAllNonArchivedForms(bool $orderByName = false, array|string|null $sites = null): array
    {
        return $this->loadAllForms(
            self::CACHE_PREFIX_ALL_NON_ARCHIVED,
            $orderByName,
            $sites,
            static fn (Query $query) => $query->andWhere(['forms.dateArchived' => null]),
        );
    }

    public function getResolvedForms(array $arguments = []): array
    {
        $limit = $arguments['limit'] ?? null;

        $sort = strtolower($arguments['sort'] ?? 'asc');
        $sort = 'desc' === $sort ? \SORT_DESC : \SORT_ASC;

        $orderBy = $arguments['orderBy'] ?? 'order';
        if (\is_string($orderBy) && !str_contains($orderBy, '.')) {
            $orderBy = 'forms.'.$orderBy;
        }

        // Query builders may treat column names containing parentheses as raw SQL.
        if (!\in_array($orderBy, self::RESOLVED_FORM_ORDER_COLUMNS, true)) {
            throw new \InvalidArgumentException('Invalid form orderBy property.');
        }

        $offset = $arguments['offset'] ?? null;

        $siteIds = $arguments['siteIds'] ?? null;
        $siteHandles = $arguments['siteHandles'] ?? null;

        unset($arguments['limit'], $arguments['orderBy'], $arguments['sort'], $arguments['offset'], $arguments['siteIds'], $arguments['siteHandles']);

        $query = (new Query())
            ->select([
                'forms.uid',
                'forms.id',
                'forms.type',
                'forms.name',
                'forms.handle',
                'forms.metadata',
                'forms.legacyTwigScopes',
                'forms.allowAdvancedReturnUrlTwig',
                'forms.'.ReturnUrlPolicy::ALLOWED_ORIGINS,
                'forms.'.ReturnUrlPolicy::LEGACY_SOURCE,
                'forms.advancedPostForwardingIntegrationId',
                'forms.spamBlockCount',
                'forms.createdByUserId',
                'forms.dateCreated',
                'forms.updatedByUserId',
                'forms.dateUpdated',
                'forms.dateArchived',
                'sites.id AS siteId',
                'sites.uid AS siteUid',
                'sites.handle AS siteHandle',
                'sites.name AS siteName',
            ])
            ->from(FormRecord::TABLE.' forms')
            ->innerJoin(FormSiteRecord::TABLE.' forms_sites', 'forms_sites.[[formId]] = forms.[[id]]')
            ->innerJoin(Table::SITES.' sites', 'sites.[[id]] = forms_sites.[[siteId]]')
            ->andWhere(['forms.dateTrashed' => null])
        ;

        if ($siteIds) {
            $query->andWhere(['sites.id' => $siteIds]);
        }

        if ($siteHandles) {
            $query->andWhere(['sites.handle' => $siteHandles]);
        }

        foreach ($arguments as $key => $value) {
            if (!str_contains($key, '.')) {
                $key = "forms.{$key}";
            }
            $query->andWhere([$key => $value]);
        }

        $query->orderBy([
            $orderBy => $sort,
            'forms.name' => \SORT_ASC,
        ]);

        if (null !== $limit) {
            $query->limit($limit);
        }

        if (null !== $offset) {
            $query->offset($offset);
        }

        $results = $query->all();

        $forms = [];
        foreach ($results as $result) {
            try {
                $forms[] = $this->createForm($result);
            } catch (InvalidFormTypeException) {
            }
        }

        return $forms;
    }

    public function getAllFormIds(?string $type = null): array
    {
        $query = $this->getFormQuery()->select('id');
        if (null !== $type) {
            $query->andWhere(['type' => $type]);
        }

        return $query->column();
    }

    public function getAllFormNames(bool $indexById = true, bool $orderByName = false): array
    {
        $query = $this->getFormQuery();
        $query->select(['forms.id', 'forms.name']);
        $forms = $query->pairs();

        if ($orderByName) {
            natcasesort($forms);
        }

        if ($indexById) {
            return $forms;
        }

        return array_values($forms);
    }

    public function getAllowedFormIds(): array
    {
        if (PermissionHelper::checkPermission(Freeform::PERMISSION_FORMS_MANAGE)) {
            return $this->getAllFormIds();
        }

        return PermissionHelper::getNestedPermissionIds(Freeform::PERMISSION_FORMS_MANAGE);
    }

    public function getAllowedWriteFormIds(): array
    {
        if (PermissionHelper::checkPermission(Freeform::PERMISSION_SUBMISSIONS_MANAGE)) {
            return $this->getFormsService()->getAllFormIds();
        }

        return PermissionHelper::getNestedPermissionIds(Freeform::PERMISSION_SUBMISSIONS_MANAGE);
    }

    public function getAllowedReadFormIds(): array
    {
        if (PermissionHelper::checkPermission(Freeform::PERMISSION_SUBMISSIONS_READ)) {
            return $this->getFormsService()->getAllFormIds();
        }

        $writeIds = $this->getAllowedWriteFormIds();
        $readIds = PermissionHelper::getNestedPermissionIds(Freeform::PERMISSION_SUBMISSIONS_READ);

        $ids = array_merge($writeIds, $readIds);
        $ids = array_filter($ids);

        return array_unique($ids);
    }

    public function getFormById(int $id, ?string $site = null, ?string $uniqueId = null): ?Form
    {
        $idKey = $this->getFormCacheKey((string) $id, $site, $uniqueId);

        return $this->cache->getOrSet(
            $idKey,
            function () use ($id, $site, $uniqueId): ?Form {
                $form = $this->loadForm(
                    static fn (Query $query) => $query->andWhere(['forms.id' => $id]),
                    $site,
                    $uniqueId,
                );

                if ($form) {
                    $handleKey = $this->getFormCacheKey($form->getHandle(), $site, $uniqueId);

                    $this->cache->set($handleKey, $form, self::CACHE_PREFIX_BY_HANDLE);
                }

                return $form;
            },
            self::CACHE_PREFIX_BY_ID,
        );
    }

    public function getFormByHandle(string $handle, ?string $site = null, ?string $uniqueId = null): ?Form
    {
        $handleKey = $this->getFormCacheKey($handle, $site, $uniqueId);

        return $this->cache->getOrSet(
            $handleKey,
            function () use ($handle, $site, $uniqueId): ?Form {
                $form = $this->loadForm(
                    static fn (Query $query) => $query->andWhere(['forms.handle' => $handle]),
                    $site,
                    $uniqueId,
                );

                if ($form) {
                    $idKey = $this->getFormCacheKey((string) $form->getId(), $site, $uniqueId);

                    $this->cache->set($idKey, $form, self::CACHE_PREFIX_BY_ID);
                }

                return $form;
            },
            self::CACHE_PREFIX_BY_HANDLE,
        );
    }

    public function getFormByHandleOrId(int|string $handleOrId, ?string $site = null, ?string $uniqueId = null): ?Form
    {
        if (is_numeric($handleOrId)) {
            return $this->getFormById($handleOrId, site: $site, uniqueId: $uniqueId);
        }

        return $this->getFormByHandle($handleOrId, $site, $uniqueId);
    }

    /**
     * Increments the spam block counter by 1.
     *
     * @return int - new spam block count
     */
    public function incrementSpamBlockCount(Form $form): int
    {
        $handle = $form->getHandle();

        return $this->cache->getOrSet(
            $handle,
            static function () use ($form): int {
                $spamBlockCount = (int) (new Query())
                    ->select(['spamBlockCount'])
                    ->from(FormRecord::TABLE)
                    ->where(['id' => $form->getId()])
                    ->scalar()
                ;

                \Craft::$app
                    ->getDb()
                    ->createCommand()
                    ->update(
                        FormRecord::TABLE,
                        ['spamBlockCount' => ++$spamBlockCount],
                        ['id' => $form->getId()]
                    )
                    ->execute()
                ;

                return $spamBlockCount;
            },
            self::CACHE_PREFIX_SPAM_COUNTS,
        );
    }

    public function deleteById(int $formId, bool $onlyIfEmpty = false, bool $trashOnly = false): bool
    {
        App::maxPowerCaptain();
        $record = $trashOnly
            ? $this->loadForm(
                static fn (Query $query) => $query->andWhere(['forms.id' => $formId])->andWhere(['not', ['forms.dateTrashed' => null]]),
                null,
                null,
                includeTrash: true,
            )
            : $this->getFormById($formId);
        if (!$record) {
            return false;
        }

        $beforeDeleteEvent = new DeleteEvent($record);
        $this->trigger(self::EVENT_BEFORE_DELETE, $beforeDeleteEvent);
        if (!$beforeDeleteEvent->isValid) {
            return false;
        }

        $transaction = \Craft::$app->getDb()->getTransaction() ?? \Craft::$app->getDb()->beginTransaction();

        try {
            // Recheck the trash state under the lock that protects submission inserts.
            $locked = \Craft::$app->db->createCommand(
                'SELECT [[dateTrashed]] FROM '.FormRecord::TABLE.' WHERE [[id]] = :id FOR UPDATE',
                [':id' => $formId],
            )->queryOne();
            if (!$locked || $trashOnly !== (null !== $locked['dateTrashed'])) {
                $transaction?->rollBack();

                return false;
            }

            if ($onlyIfEmpty) {
                if ((new Query())->from(Submission::TABLE)->where(['formId' => $formId])->exists()) {
                    $transaction?->rollBack();

                    return false;
                }
            } else {
                $submissionIds = (new Query())->select(['id'])->from(Submission::TABLE)->where(['formId' => $formId]);
                foreach ($submissionIds->batch() as $submissions) {
                    \Craft::$app
                        ->db
                        ->createCommand()
                        ->delete(Table::ELEMENTS, ['id' => array_column($submissions, 'id')])
                        ->execute()
                    ;
                }
            }

            $affectedRows = \Craft::$app
                ->getDb()
                ->createCommand()
                ->delete(FormRecord::TABLE, ['id' => $formId])
                ->execute()
            ;

            if ($affectedRows) {
                FormPermissionCleanup::revoke($formId);
            }

            $transaction?->commit();

            \Craft::$app
                ->getDb()
                ->createCommand()
                ->dropTableIfExists(Submission::generateContentTableName($formId, $record->getHandle()))
                ->execute()
            ;

            $this->trigger(self::EVENT_AFTER_DELETE, new DeleteEvent($record));
            $this->clearFormCache();

            return (bool) $affectedRows;
        } catch (\Throwable $exception) {
            if (null !== $transaction) {
                $transaction->rollBack();
            }

            throw $exception;
        }
    }

    public function clearFormCache(): void
    {
        $this->cache->clear();
    }

    public function renderFormTemplate(Form $form, ?string $templateName): ?Markup
    {
        $settings = $this->getSettingsService();
        if (empty($templateName)) {
            return null;
        }

        $customTemplates = $settings->getCustomFormTemplates();
        $solspaceTemplates = $settings->getSolspaceFormTemplates();

        $fallback = null;
        $templateMode = View::TEMPLATE_MODE_SITE;
        $templatePath = null;
        $sampleTemplateName = null;
        foreach ($customTemplates as $template) {
            if (str_ends_with($template->getFilePath(), $templateName)) {
                $templatePath = $template->getFilePath();

                break;
            }
        }

        if (!$templatePath) {
            foreach ($solspaceTemplates as $template) {
                if (self::FALLBACK_TEMPLATE === $template->getFileName()) {
                    $fallback = $template;
                }

                if (str_ends_with($template->getFilePath(), $templateName)) {
                    $templatePath = $template->getFilePath();
                    $templateMode = View::TEMPLATE_MODE_CP;
                    $sampleTemplateName = $template->getFileName();

                    break;
                }
            }
        }

        if (null === $templatePath || !file_exists($templatePath)) {
            $templatePath = $fallback?->getFilePath();
            $templateMode = View::TEMPLATE_MODE_CP;
            $sampleTemplateName = $fallback?->getFileName();

            Freeform::getInstance()
                ->logger
                ->getLogger('templates')
                ->warning(
                    \sprintf(
                        "Form template '%s' not found for form #%d '%s'. Using fallback template '%s'",
                        $templateName,
                        $form->getId(),
                        $form->getName(),
                        $fallback?->getFileName() ?? self::FALLBACK_TEMPLATE,
                    )
                )
            ;
        }

        // Resolve the actual template, including preview/demo overrides and custom
        // templates with sample filenames, before choosing the banner treatment.
        $form->getAttributes()->getForm()->replace(
            'data-freeform-sample-dark',
            PreviewState::isDark($sampleTemplateName, View::TEMPLATE_MODE_CP !== $templateMode),
        );

        $output = \Craft::$app->view->renderString(
            file_get_contents($templatePath),
            ['form' => $form],
            $templateMode,
        );

        return Template::raw($output);
    }

    public function renderSuccessTemplate(Form $form): ?Markup
    {
        $settings = $this->getSettingsService();
        $templateName = $form->getSettings()->getBehavior()->successTemplate;
        if (empty($templateName)) {
            return null;
        }

        $templates = $settings->getSuccessTemplates();

        $templatePath = null;
        foreach ($templates as $template) {
            if ($template->getFileName() === $templateName) {
                $templatePath = $template->getFilePath();
                //  $templatePath = str_replace(\Craft::getAlias('@templates'), '', $templatePath);

                break;
            }
        }

        //  if (null === $templatePath) {
        if (null === $templatePath || !file_exists($templatePath)) {
            throw new FreeformException(
                Freeform::t(
                    "Success template '{name}' not found",
                    ['name' => $templateName]
                )
            );
        }

        //  $output = \Craft::$app->view->renderTemplate(
        //      $templatePath,
        $output = \Craft::$app->view->renderString(
            file_get_contents($templatePath),
            ['form' => $form]
        );

        return Template::raw($output);
    }

    public function isSpamBehaviorSimulateSuccess(): bool
    {
        return $this->getSettingsService()->isSpamBehaviorSimulatesSuccess();
    }

    public function isSpamBehaviorReloadForm(): bool
    {
        return $this->getSettingsService()->isSpamBehaviorReloadForm();
    }

    public function isSpamFolderEnabled(): bool
    {
        return $this->getSettingsService()->isSpamFolderEnabled();
    }

    public function isAjaxEnabledByDefault(): bool
    {
        return $this->getSettingsService()->isAjaxEnabledByDefault();
    }

    public function addFormPluginScripts(RenderTagEvent $event): void
    {
        if ($event->isScriptsDisabled()) {
            return;
        }

        if (!$event->isGenerateTag()) {
            return;
        }

        $event->addScript($this->getSettingsService()->getPluginJsPath());
        $event->addStylesheet($this->getSettingsService()->getPluginCssPath());
    }

    public function collectScripts(CollectScriptsEvent $event): void
    {
        $event->addScript('freeform', $this->getSettingsService()->getPluginJsPath());
        $event->addStylesheet('freeform', $this->getSettingsService()->getPluginCssPath());
    }

    public function shouldScrollToAnchor(Form $form): bool
    {
        return $this->isAutoscrollToErrorsEnabled() && $form->isFormPosted();
    }

    public function isAutoscrollToErrorsEnabled(): bool
    {
        return $this->getSettingsService()->isAutoScrollToErrors();
    }

    public function isFormSubmitDisable(): bool
    {
        return $this->getSettingsService()->isFormSubmitDisable();
    }

    public function getDefaultFormattingTemplate(): string
    {
        $settings = $this->getSettingsService();
        $model = $settings->getSettingsModel();
        $default = $model->defaults->settings->general->formattingTemplate->getValue();
        if ('' === $default) {
            return '';
        }

        $templateList = [];
        if ($model->defaults->includeSampleTemplates) {
            foreach ($settings->getSolspaceFormTemplates() as $formTemplate) {
                $templateList[] = $formTemplate->getFileName();
            }
        }

        foreach ($settings->getCustomFormTemplates() as $formTemplate) {
            $templateList[] = $formTemplate->getFileName();
        }

        if (\in_array($default, $templateList, true)) {
            return $default;
        }

        return array_shift($templateList) ?? 'flexbox.html';
    }

    public function getReturnUrl(Form $form): ?string
    {
        $submission = $form->getSubmission();

        try {
            $request = \Craft::$app->getRequest();

            $postedReturnUrl = $request->post(Form::RETURN_URI_KEY);
            $override = \is_string($postedReturnUrl) && '' !== $postedReturnUrl
                ? \Craft::$app->security->validateData($postedReturnUrl)
                : false;

            $source = false === $override ? $form->getReturnUrl() : $override;

            try {
                // A site template can supply its own destination via the authenticated override.
                $returnUrl = false !== $override && $source !== $form->getReturnUrl()
                    ? ReturnUrlPolicy::validateDestination($this->renderReturnUrlSource($form, $source))
                    : $this->renderReturnUrlTwig($form, $source);
            } catch (TwigError) {
                $returnUrl = null;
            }

            $event = new ReturnUrlEvent($form, $submission, $returnUrl);
            Event::trigger(Form::class, Form::EVENT_GENERATE_RETURN_URL, $event);
            $returnUrl = $event->getReturnUrl();

            if (!$returnUrl && '' === trim($source)) {
                $returnUrl = $request->getUrl();
            }

            return ReturnUrlPolicy::validateDestination($returnUrl);
        } catch (Exception|InvalidConfigException|TwigError) {
        }

        return null;
    }

    public function renderReturnUrlTwig(Form $form, string $url, array $variables = []): ?string
    {
        return ReturnUrlPolicy::validateRendered(
            $this->renderReturnUrlSource($form, $url, $variables),
            $url,
            $form->getReturnUrlAllowedOrigins(),
            $form->getLegacyReturnUrlSource(),
        );
    }

    public function getFormsFromQuery(Query $query): array
    {
        $baseQuery = $this->getFormQuery();
        $query
            ->select($baseQuery->select)
            ->from($baseQuery->from)
            ->andWhere($baseQuery->where)
        ;

        $results = $query->all();

        $forms = [];
        foreach ($results as $result) {
            try {
                $form = $this->reuseOrCreateForm($result);

                $forms[] = $form;
                $this->cache->set((string) $form->getId(), $form, self::CACHE_PREFIX_BY_ID);
                $this->cache->set($form->getHandle(), $form, self::CACHE_PREFIX_BY_HANDLE);
            } catch (InvalidFormTypeException) {
            }
        }

        return $forms;
    }

    public function getFormQuery(bool $includeTrash = false): Query
    {
        return (new Query())
            ->select(
                [
                    'forms.uid',
                    'forms.id',
                    'forms.type',
                    'forms.name',
                    'forms.handle',
                    'forms.metadata',
                    'forms.allowAdvancedReturnUrlTwig',
                    'forms.'.ReturnUrlPolicy::ALLOWED_ORIGINS,
                    'forms.'.ReturnUrlPolicy::LEGACY_SOURCE,
                    'forms.allowAdvancedSaveRedirectTwig',
                    'forms.legacyTwigScopes',
                    'forms.advancedPostForwardingIntegrationId',
                    'forms.spamBlockCount',
                    'forms.createdByUserId',
                    'forms.dateCreated',
                    'forms.updatedByUserId',
                    'forms.dateUpdated',
                    'forms.dateArchived',
                ]
            )
            ->from(FormRecord::TABLE.' forms')
            ->andWhere($includeTrash ? [] : ['forms.dateTrashed' => null])
            ->orderBy(['forms.order' => \SORT_ASC, 'forms.name' => \SORT_ASC])
        ;
    }

    /**
     * Single source of truth for form handle uniqueness, used by the new-form modal, AI generation and form duplication.
     *
     * Returns a form handle that does not collide with any other existing form handles.
     * Appends an incrementing number when necessary (e.g. "brevoTest" -> "brevoTest1" -> "brevoTest2").
     */
    public function getUniqueHandle(string $handle): string
    {
        $handle = trim($handle);
        if ('' === $handle) {
            $handle = 'form';
        }

        $iterations = 0;
        while (FormRecord::find()->where(['handle' => $handle])->exists()) {
            $handle = StringHelper::incrementStringWithNumber($handle);
            if (++$iterations > 1000) {
                break;
            }
        }

        return $handle;
    }

    /**
     * Single source of truth for unique form name + handle pairs, used by the new-form modal, AI generation and form duplication.
     * Returns a form [name, handle] pair that does not duplicate against any existing form handle.
     *
     * When a duplicate forces the handle to change, the trailing number is mirrored onto the name too,
     * keeping the two in sync (e.g. handle "brevoTest1" -> name "Brevo Test 1").
     */
    public function getUniqueNameAndHandle(string $name, string $handle): array
    {
        $uniqueHandle = $this->getUniqueHandle($handle);

        if ($uniqueHandle !== $handle && preg_match('/(\d+)$/', $uniqueHandle, $matches)) {
            $baseName = trim($name);
            if ('' !== $baseName) {
                $name = trim((string) preg_replace('/\s*\d+$/', '', $baseName)).' '.$matches[1];
            }
        }

        return [$name, $uniqueHandle];
    }

    private function renderReturnUrlSource(Form $form, string $url, array $variables = []): string
    {
        $context = ['form' => $form, 'submission' => $form->getSubmission()] + $variables;

        return $form->allowsAdvancedReturnUrlTwig($url) && !BasicTwig::isBasic($url)
            ? \Craft::$app->view->renderString($url, $context)
            : FormTemplateTwig::render($url, $context);
    }

    private function attachSitesToQuery(Query $query, array|string|null $sites = null): void
    {
        if (null === $sites) {
            return;
        }

        if (\is_string($sites)) {
            $sites = [$sites];
        }

        $sites = array_filter($sites);

        $query
            // We need these values so translation lookups can resolve labels for the selected site.
            ->addSelect([
                'sites.id AS siteId',
                'sites.uid AS siteUid',
                'sites.handle AS siteHandle',
                'sites.name AS siteName',
            ])
            ->leftJoin(FormSiteRecord::TABLE.' fs', 'fs.[[formId]] = forms.[[id]]')
            ->leftJoin(Table::SITES.' sites', 'sites.[[id]] = fs.[[siteId]]')
            ->andWhere([
                'or',
                ['in', 'sites.[[handle]]', $sites],
                ['not', ['exists', (new Query())->from(FormSiteRecord::TABLE.' fs_check')->where('[[fs_check.formId]] = [[forms.id]]')]],
            ])
        ;
    }

    /**
     * Shared backend for {@see getAllForms()} and {@see getAllNonArchivedForms()}.
     * The `$cachePrefix` argument scopes the cache so the two methods do not
     * pollute each other (an archived-vs-not-archived result set must not be
     * served from the opposite cache slot).
     *
     * The cached payload is always in DB-`order` order — sorting by name is
     * applied to the returned (copied) array on read so that we don't need to
     * cache a second variant or include `$orderByName` in the cache key.
     */
    private function loadAllForms(
        string $cachePrefix,
        bool $orderByName,
        array|string|null $sites,
        ?callable $queryModifier = null,
    ): array {
        if ($sites && \is_array($sites)) {
            sort($sites);
        }

        $key = null !== $sites ? md5(json_encode($sites)) : 'all';

        $forms = $this->cache->getOrSet(
            $key,
            function () use ($sites, $queryModifier): array {
                $query = $this->getFormQuery();

                if ($queryModifier) {
                    $queryModifier($query);
                }

                $this->attachSitesToQuery($query, $sites);

                $query->orderBy(['forms.order' => \SORT_ASC]);

                $forms = [];
                foreach ($query->all() as $result) {
                    try {
                        // Site specific query contains the translation context, so we cannot reuse the generic cached Form instance.
                        if (null !== $sites) {
                            $form = $this->createForm($result);
                        } else {
                            $form = $this->reuseOrCreateForm($result);
                        }

                        $forms[$form->getId()] = $form;

                        if (null !== $sites) {
                            $site = $form->getSiteHandle();
                        } else {
                            $site = null;
                        }

                        $idKey = $this->getFormCacheKey((string) $form->getId(), $site);
                        $handleKey = $this->getFormCacheKey((string) $form->getHandle(), $site);

                        $this->cache->set($idKey, $form, self::CACHE_PREFIX_BY_ID);
                        $this->cache->set($handleKey, $form, self::CACHE_PREFIX_BY_HANDLE);
                    } catch (InvalidFormTypeException) {
                    }
                }

                return $forms;
            },
            $cachePrefix,
        );

        if ($orderByName) {
            uasort(
                $forms,
                static fn (Form $a, Form $b) => strcmp((string) $a->getName(), (string) $b->getName()),
            );
        }

        return $forms;
    }

    /**
     * Executes a single-form lookup query (used by both {@see getFormById()}
     * and {@see getFormByHandle()}) and returns a constructed Form, or null
     * when no row matches.
     *
     * When `$uniqueId` is empty the result goes through {@see reuseOrCreateForm()}
     * so the canonical Form instance is preserved across cache populations.
     * `$uniqueId`-tagged variants (AB tests, multi-instance rendering) must
     * always be standalone instances and bypass the reuse step.
     */
    private function loadForm(callable $whereModifier, ?string $site, ?string $uniqueId, bool $includeTrash = false): ?Form
    {
        $query = $this->getFormQuery($includeTrash);
        $whereModifier($query);
        $this->attachSitesToQuery($query, $site);

        $result = $query->one();
        if (!$result) {
            return null;
        }

        if ($uniqueId) {
            $result['uniqueId'] = $uniqueId;
        }

        try {
            if ($uniqueId || $site || $includeTrash) {
                return $this->createForm($result);
            }

            return $this->reuseOrCreateForm($result);
        } catch (InvalidFormTypeException) {
            return null;
        }
    }

    /**
     * Returns the already-cached Form instance for the given row when one
     * exists, otherwise creates a new instance via {@see createForm()}.
     *
     * This prevents `getAllForms()` / `getAllNonArchivedForms()` from silently
     * replacing the canonical Form instance that callers obtained earlier via
     * `getFormById()` / `getFormByHandle()`. Without this, lazy services that
     * load all forms during cache warming (e.g. `FieldProvider`) would bind
     * runtime state — fields, layouts, render properties — to a brand new
     * Form object that no caller actually holds a reference to, while the
     * Form being rendered loses access to that state.
     */
    private function reuseOrCreateForm(array $data): Form
    {
        $id = $data['id'] ?? null;
        if (null !== $id) {
            $existing = $this->cache->get((string) $id, self::CACHE_PREFIX_BY_ID);
            if ($existing instanceof Form) {
                return $existing;
            }
        }

        return $this->createForm($data);
    }

    private function createForm(array $data): Form
    {
        $data['metadata'] = JsonHelper::decode($data['metadata'] ?: '{}', true);

        $type = $data['type'] ?? null;

        try {
            $reflection = new \ReflectionClass($type);
        } catch (\ReflectionException) {
            throw new InvalidFormTypeException(
                \sprintf('Unregistered form type used: "%s"', $type)
            );
        }

        if (!$reflection->isSubclassOf(Form::class)) {
            throw new InvalidFormTypeException(
                \sprintf('Unregistered form type used: "%s"', $type)
            );
        }

        $settings = new FormSettings($data['metadata'], $this->propertyProvider);

        return new $type(
            $data,
            $settings,
            new PropertyAccessor(),
            $this->translationProvider,
        );
    }

    private function addFormManagePermissionToUser($formId): void
    {
        if (\Craft::Pro !== \Craft::$app->getEdition()) {
            return;
        }

        $userId = \Craft::$app->getUser()->id;
        $permissions = \Craft::$app->getUserPermissions()->getPermissionsByUserId($userId);
        $permissions[] = PermissionHelper::prepareNestedPermission(Freeform::PERMISSION_FORMS_MANAGE, $formId);

        \Craft::$app->getUserPermissions()->saveUserPermissions($userId, $permissions);
    }

    private function getFormCacheKey(string $key, ?string $site = null, ?string $uniqueId = null): string
    {
        return implode(':', array_filter([$key, $site, $uniqueId], static fn ($part) => null !== $part && '' !== $part));
    }
}
