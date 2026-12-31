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

use CraftCms\Cms\Edition;
use CraftCms\Cms\Support\Facades\UserPermissions;
use CraftCms\Cms\Support\Template;
use CraftCms\Cms\View\TemplateMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Solspace\Freeform\Bundles\Attributes\Property\PropertyProvider;
use Solspace\Freeform\Bundles\Permissions\FormPermissionCleanup;
use Solspace\Freeform\Bundles\Translations\TranslationProvider;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\Forms\AfterDeleteEvent;
use Solspace\Freeform\Events\Forms\BeforeDeleteEvent;
use Solspace\Freeform\Events\Forms\CollectScriptsEvent;
use Solspace\Freeform\Events\Forms\RenderTagEvent;
use Solspace\Freeform\Events\Forms\ReturnUrlEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Form\Settings\Settings as FormSettings;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Cache\Memo;
use Solspace\Freeform\Library\Database\FormHandlerInterface;
use Solspace\Freeform\Library\Database\SoftSchema;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Exceptions\FormExceptions\InvalidFormTypeException;
use Solspace\Freeform\Library\Exceptions\FreeformException;
use Solspace\Freeform\Library\Helpers\JsonHelper;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Helpers\PreviewState;
use Solspace\Freeform\Library\Helpers\SecurityHelper;
use Solspace\Freeform\Library\Helpers\StringHelper;
use Solspace\Freeform\Library\Security\ReturnUrlPolicy;
use Solspace\Freeform\Library\Templates\BasicTwig;
use Solspace\Freeform\Library\Templates\FormTemplateTwig;
use Solspace\Freeform\Models\Eloquent\FormRepository;
use Solspace\Freeform\Records\Form\FormSiteRecord;
use Solspace\Freeform\Records\FormRecord;
use Symfony\Component\PropertyAccess\PropertyAccessor;
use Twig\Error\Error as TwigError;
use Twig\Markup;

use function CraftCms\Cms\craftAuth;
use function CraftCms\Cms\maxPowerCaptain;
use function CraftCms\Cms\renderString;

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

    /** Craft 6 Eloquent read path. Lazily resolved; null until first use. */
    private ?FormRepository $eloquentForms = null;
    private bool $eloquentFormsFailed = false;

    public function __construct(
        private PropertyProvider $propertyProvider,
        private TranslationProvider $translationProvider,
        ?array $config = [],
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
            static fn (Builder $query) => $query->whereNull('forms.dateArchived'),
            true,
        );
    }

    public function getResolvedForms(array $arguments = []): array
    {
        $limit = $arguments['limit'] ?? null;

        $sort = 'desc' === strtolower($arguments['sort'] ?? 'asc') ? 'desc' : 'asc';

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

        $query = DB::table(FormRecord::TABLE_STD.' as forms')
            ->select([
                'forms.uid',
                'forms.id',
                'forms.type',
                'forms.name',
                'forms.handle',
                'forms.metadata',
                'forms.returnUrlAllowedOrigins',
                'forms.legacyReturnUrlSource',
                'forms.allowAdvancedReturnUrlTwig',
                'forms.allowAdvancedSaveRedirectTwig',
                'forms.advancedPostForwardingIntegrationId',
                'forms.advancedPostForwardingUrlHash',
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
            ->join(FormSiteRecord::TABLE.' as forms_sites', 'forms_sites.formId', '=', 'forms.id')
            ->join('sites as sites', 'sites.id', '=', 'forms_sites.siteId')
        ;

        $this->excludeTrashedForms($query);
        if ($siteIds) {
            $query->whereIn('sites.id', $siteIds);
        }

        if ($siteHandles) {
            $query->whereIn('sites.handle', $siteHandles);
        }

        foreach ($arguments as $key => $value) {
            if (!str_contains($key, '.')) {
                $key = "forms.{$key}";
            }
            if (\is_array($value)) {
                $query->whereIn($key, $value);
            } else {
                $query->where($key, $value);
            }
        }

        $query
            ->orderBy($orderBy, $sort)
            ->orderBy('forms.name', 'asc')
        ;

        if (null !== $limit) {
            $query->limit($limit);
        }

        if (null !== $offset) {
            $query->offset($offset);
        }

        $forms = [];
        foreach ($query->get() as $result) {
            try {
                $forms[] = $this->createForm((array) $result);
            } catch (InvalidFormTypeException) {
            }
        }

        return $forms;
    }

    public function getAllFormIds(?string $type = null): array
    {
        $query = $this->excludeTrashedForms(DB::table(FormRecord::TABLE_STD.' as forms'))
            ->orderBy('forms.order', 'asc')
            ->orderBy('forms.name', 'asc')
        ;
        if (null !== $type) {
            $query->where('forms.type', $type);
        }

        return array_map('intval', $query->pluck('forms.id')->all());
    }

    public function getAllFormNames(bool $indexById = true, bool $orderByName = false): array
    {
        $forms = $this->excludeTrashedForms(DB::table(FormRecord::TABLE_STD.' as forms'))
            ->orderBy('forms.order', 'asc')
            ->orderBy('forms.name', 'asc')
            ->pluck('forms.name', 'forms.id')
            ->all()
        ;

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
                    static fn (Builder $query) => $query->where('forms.id', $id),
                    $site,
                    $uniqueId,
                    static fn (FormRepository $repository) => $repository->findRowById($id),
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
                    static fn (Builder $query) => $query->where('forms.handle', $handle),
                    $site,
                    $uniqueId,
                    static fn (FormRepository $repository) => $repository->findRowByHandle($handle),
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
                $spamBlockCount = (int) DB::table(FormRecord::TABLE_STD)
                    ->where('id', $form->getId())
                    ->value('spamBlockCount')
                ;

                DB::table(FormRecord::TABLE_STD)
                    ->where('id', $form->getId())
                    ->update(['spamBlockCount' => ++$spamBlockCount])
                ;

                return $spamBlockCount;
            },
            self::CACHE_PREFIX_SPAM_COUNTS,
        );
    }

    public function deleteById(int $formId, bool $onlyIfEmpty = false, bool $trashOnly = false): bool
    {
        maxPowerCaptain();
        $supportsTrash = Schema::hasColumn(FormRecord::TABLE_STD, 'dateTrashed');
        if ($trashOnly && !$supportsTrash) {
            return false;
        }

        $record = $trashOnly
            ? $this->loadForm(
                static fn (Builder $query) => $query->where('forms.id', $formId)->whereNotNull('forms.dateTrashed'),
                null,
                null,
                includeTrash: true,
            )
            : $this->getFormById($formId);
        if (!$record) {
            return false;
        }

        $beforeDeleteEvent = new BeforeDeleteEvent($record);
        app(FreeformDispatcher::class)->dispatch($beforeDeleteEvent);
        if (!$beforeDeleteEvent->isValid) {
            return false;
        }

        $affectedRows = DB::transaction(static function () use ($formId, $onlyIfEmpty, $trashOnly, $supportsTrash): int {
            $formQuery = DB::table(FormRecord::TABLE_STD)->where('id', $formId);
            $row = (clone $formQuery)->lockForUpdate()->first($supportsTrash ? ['dateTrashed'] : ['id']);
            if (!$row || $trashOnly !== (null !== ($row->dateTrashed ?? null))) {
                return 0;
            }

            $submissions = DB::table(Submission::TABLE_STD)->where('formId', $formId);
            if ($onlyIfEmpty && (clone $submissions)->lockForUpdate()->first(['id'])) {
                return 0;
            }
            if (!$onlyIfEmpty) {
                $submissions->select('id')->chunkById(100, static function ($rows): void {
                    DB::table('elements')->whereIn('id', $rows->pluck('id')->all())->delete();
                });
            }

            $deleted = $formQuery->delete();
            if ($deleted) {
                FormPermissionCleanup::revoke($formId);
            }

            return $deleted;
        });

        if (!$affectedRows) {
            return false;
        }

        $contentTable = Submission::generateContentTableName($formId, $record->getHandle());
        Schema::dropIfExists(SoftSchema::softName($contentTable));
        $this->clearFormCache();
        app(FreeformDispatcher::class)->dispatch(new AfterDeleteEvent($record));

        return true;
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
        $templateMode = TemplateMode::Site;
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
                    $templateMode = TemplateMode::Cp;
                    $sampleTemplateName = $template->getFileName();

                    break;
                }
            }
        }

        if (null === $templatePath || !file_exists($templatePath)) {
            $templatePath = $fallback?->getFilePath();
            $templateMode = TemplateMode::Cp;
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
            PreviewState::isDark($sampleTemplateName, TemplateMode::Cp !== $templateMode),
        );

        $output = renderString(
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
                //  $templatePath = str_replace(\Solspace\Freeform\Library\Helpers\ResourceUrlHelper::alias('@templates'), '', $templatePath);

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

        $output = renderString(file_get_contents($templatePath), ['form' => $form]);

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
            $request = request();
            $postedReturnUrl = $request->post(Form::RETURN_URI_KEY);
            $override = \is_string($postedReturnUrl) && '' !== $postedReturnUrl
                ? SecurityHelper::validateData($postedReturnUrl)
                : false;
            $configured = $form->getReturnUrl();
            $source = false === $override ? $configured : $override;
            $variables = ['form' => $form, 'submission' => $submission];

            try {
                $returnUrl = $source === $configured
                    ? $this->renderReturnUrlTwig($form)
                    : ReturnUrlPolicy::validateDestination(FormTemplateTwig::render($source, $variables));
            } catch (TwigError) {
                $returnUrl = null;
            }

            $event = app(FreeformDispatcher::class)->dispatch(
                new ReturnUrlEvent($form, $submission, $returnUrl)
            );
            $returnUrl = $event->getReturnUrl();

            if (null === $returnUrl && '' === trim($source)) {
                $returnUrl = $request->url();
            }

            return ReturnUrlPolicy::validateDestination($returnUrl);
        } catch (\Throwable) {
        }

        return null;
    }

    public function renderReturnUrlTwig(Form $form, array $variables = [], ?callable $renderAdvanced = null): ?string
    {
        $source = $form->getReturnUrl();
        $behavior = $form->getSettings()->getBehavior();
        $variables += ['form' => $form, 'submission' => $form->getSubmission()];

        try {
            $rendered = $behavior->allowAdvancedReturnUrlTwig && !BasicTwig::isBasic($source)
                ? ($renderAdvanced ?? renderString(...))($source, $variables)
                : FormTemplateTwig::render($source, $variables);
        } catch (TwigError) {
            return null;
        }

        return ReturnUrlPolicy::validateRendered($rendered, $source, $behavior->returnUrlAllowedOrigins, $form->getLegacyReturnUrlSource());
    }

    /**
     * Illuminate form row query for site-scoped lookups
     * ({@see attachSitesToQuery}) — was craft\db\Query.
     *
     * @deprecated external callers should use {@see getAllForms()} / {@see getAllFormIds()} /
     *             {@see getAllFormNames()} or Illuminate `DB::table(FormRecord::TABLE_STD)`
     */
    public function getFormQuery(bool $includeTrash = false): Builder
    {
        $query = DB::table(FormRecord::TABLE_STD.' as forms')
            ->select([
                'forms.uid',
                'forms.id',
                'forms.type',
                'forms.name',
                'forms.handle',
                'forms.metadata',
                'forms.returnUrlAllowedOrigins',
                'forms.legacyReturnUrlSource',
                'forms.allowAdvancedReturnUrlTwig',
                'forms.allowAdvancedSaveRedirectTwig',
                'forms.advancedPostForwardingIntegrationId',
                'forms.advancedPostForwardingUrlHash',
                'forms.spamBlockCount',
                'forms.createdByUserId',
                'forms.dateCreated',
                'forms.updatedByUserId',
                'forms.dateUpdated',
                'forms.dateArchived',
            ])
            ->orderBy('forms.order', 'asc')
            ->orderBy('forms.name', 'asc')
        ;

        return $includeTrash ? $query : $this->excludeTrashedForms($query);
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

    /**
     * Test seam / manual override for the Eloquent form reader. Pass null to re-evaluate availability.
     */
    public function setEloquentFormRepository(?FormRepository $repository): void
    {
        $this->eloquentForms = $repository;
        $this->eloquentFormsFailed = false;
    }

    private function excludeTrashedForms(Builder $query): Builder
    {
        if (Schema::hasColumn(FormRecord::TABLE_STD, 'dateTrashed')) {
            $query->whereNull('forms.dateTrashed');
        }

        return $query;
    }

    private function attachSitesToQuery(Builder $query, array|string|null $sites = null): void
    {
        if (null === $sites) {
            return;
        }

        if (\is_string($sites)) {
            $sites = [$sites];
        }

        $sites = array_filter($sites);

        // Illuminate joins/where.
        $query
            // We need these values so translation lookups can resolve labels for the selected site.
            ->addSelect([
                'sites.id AS siteId',
                'sites.uid AS siteUid',
                'sites.handle AS siteHandle',
                'sites.name AS siteName',
            ])
            ->leftJoin(FormSiteRecord::TABLE.' as fs', 'fs.formId', '=', 'forms.id')
            ->leftJoin('sites as sites', 'sites.id', '=', 'fs.siteId')
            ->where(static function (Builder $outer) use ($sites): void {
                $outer->whereIn('sites.handle', $sites)
                    ->orWhereNotExists(static function (Builder $sub): void {
                        $sub->selectRaw('1')
                            ->from(FormSiteRecord::TABLE.' as fs_check')
                            ->whereColumn('fs_check.formId', 'forms.id')
                        ;
                    })
                ;
            })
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
        bool $excludeArchived = false,
    ): array {
        if ($sites && \is_array($sites)) {
            sort($sites);
        }

        $key = null !== $sites ? md5(json_encode($sites)) : 'all';

        $forms = $this->cache->getOrSet(
            $key,
            function () use ($sites, $queryModifier, $excludeArchived): array {
                $rows = $this->fetchAllFormRows($sites, $queryModifier, $excludeArchived);

                $forms = [];
                foreach ($rows as $result) {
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
    private function loadForm(
        callable $whereModifier,
        ?string $site,
        ?string $uniqueId,
        ?callable $eloquentLookup = null,
        bool $includeTrash = false,
    ): ?Form {
        $result = null;
        $resolved = false;

        // Site-scoped lookups need the freeform_forms_sites/sites joins.
        if (!$includeTrash && null === $site && $eloquentLookup) {
            $repository = $this->getEloquentForms();
            if ($repository) {
                try {
                    $result = $eloquentLookup($repository);
                    $resolved = true;
                } catch (\Throwable $exception) {
                    $this->disableEloquentForms($exception);
                }
            }
        }

        if (!$resolved) {
            $query = $this->getFormQuery($includeTrash);
            $whereModifier($query);
            $this->attachSitesToQuery($query, $site);

            $row = $query->first();
            $result = $row ? (array) $row : null;
        }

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
     * Rows for {@see loadAllForms()}. Uses the Craft 6 Eloquent repository when it is enabled and the query is
     * not site-scoped, otherwise Illuminate (also the fallback when Eloquent throws).
     *
     * @return array<int, array<string, mixed>>
     */
    private function fetchAllFormRows(array|string|null $sites, ?callable $queryModifier, bool $excludeArchived): array
    {
        if (null === $sites) {
            $repository = $this->getEloquentForms();
            if ($repository) {
                try {
                    return $repository->allRows($excludeArchived);
                } catch (\Throwable $exception) {
                    $this->disableEloquentForms($exception);
                }
            }
        }

        $query = $this->getFormQuery();

        if ($queryModifier) {
            $queryModifier($query);
        }

        $this->attachSitesToQuery($query, $sites);

        $query->orderBy('forms.order', 'asc');

        return $query->get()->map(static fn ($row): array => (array) $row)->all();
    }

    /**
     * Opt-in Craft 6 Eloquent reader. Null on Craft 5 or when `FREEFORM_ELOQUENT_FORMS` is off.
     */
    private function getEloquentForms(): ?FormRepository
    {
        if (null === $this->eloquentForms) {
            if ($this->eloquentFormsFailed || !FormRepository::isAvailable()) {
                return null;
            }

            $this->eloquentForms = new FormRepository();
        }

        return $this->eloquentForms;
    }

    private function disableEloquentForms(\Throwable $exception): void
    {
        // Fall back to ActiveRecord/Yii for the rest of the request and say why.
        $this->eloquentForms = null;
        $this->eloquentFormsFailed = true;

        Log::error('Freeform Eloquent form read failed, falling back to ActiveRecord: '.$exception->getMessage(), ['category' => __METHOD__]);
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
        if (Edition::Pro !== Edition::get()) {
            return;
        }

        $userId = craftAuth()->id();
        $permissions = UserPermissions::getPermissionsByUserId($userId)->all();
        $permissions[] = PermissionHelper::prepareNestedPermission(Freeform::PERMISSION_FORMS_MANAGE, $formId);

        UserPermissions::saveUserPermissions($userId, $permissions);
    }

    private function getFormCacheKey(string $key, ?string $site = null, ?string $uniqueId = null): string
    {
        return implode(':', array_filter([$key, $site, $uniqueId], static fn ($part) => null !== $part && '' !== $part));
    }
}
