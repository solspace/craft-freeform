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

namespace Solspace\Freeform;

use CraftCms\Aliases\Aliases;
use CraftCms\Cms\Cms;
use CraftCms\Cms\Cp\Data\NavItem;
use CraftCms\Cms\Cp\Icons;
use CraftCms\Cms\Cp\IconSets;
use CraftCms\Cms\Database\MigrationRepository;
use CraftCms\Cms\Database\Table;
use CraftCms\Cms\Field\FieldTypes;
use CraftCms\Cms\Plugin\Concerns\HasCommands;
use CraftCms\Cms\Plugin\Concerns\HasViews;
use CraftCms\Cms\Plugin\Contracts\PluginInterface;
use CraftCms\Cms\Plugin\Events\PluginInstalled;
use CraftCms\Cms\Plugin\Plugin;
use CraftCms\Cms\Search\Events\KeywordsIndexing;
use CraftCms\Cms\Search\Events\SearchStarting;
use CraftCms\Cms\Site\Events\SiteSaved;
use CraftCms\Cms\Support\Facades\Plugins;
use CraftCms\Cms\Support\Facades\ProjectConfig;
use CraftCms\Cms\Support\Path;
use CraftCms\Cms\Support\Url;
use CraftCms\Cms\Twig\Twig;
use CraftCms\Cms\Twig\Variables\CraftVariable as SoftCraftVariable;
use Illuminate\Console\Command;
use Illuminate\Database\Events\MigrationStarted;
use Illuminate\Database\Migrations\MigrationRepositoryInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event as SoftEvent;
use Illuminate\Support\Facades\Schema;
use Solspace\Freeform\Attributes\Property\Implementations\Notifications\NotificationTemplates\NotificationTemplateTransformer;
use Solspace\Freeform\Bundles\Attributes\Property\PropertyProvider;
use Solspace\Freeform\Bundles\Fields\FieldProvider;
use Solspace\Freeform\Bundles\Form\FormUserProvider;
use Solspace\Freeform\Bundles\Mcp\McpRegistration;
use Solspace\Freeform\Bundles\Notifications\Providers\NotificationTemplateProvider;
use Solspace\Freeform\Bundles\Permissions\DataUtilityPermissionUpgrade;
use Solspace\Freeform\Bundles\Permissions\PermissionsBundle;
use Solspace\Freeform\Bundles\Rules\RuleProvider;
use Solspace\Freeform\Bundles\Rules\Types\NotificationRuleProvider;
use Solspace\Freeform\Bundles\Translations\TranslationProvider;
use Solspace\Freeform\Console\Commands\ConvertLegacyQueueJobsCommand;
use Solspace\Freeform\Console\Commands\DatabaseCheckIntegrityCommand;
use Solspace\Freeform\Console\Commands\DatabaseDeleteOrphansCommand;
use Solspace\Freeform\Console\Commands\DatabaseRepairForeignKeysCommand;
use Solspace\Freeform\Console\Commands\ExportNotificationsRunCommand;
use Solspace\Freeform\Console\Commands\FormsSitesCommand;
use Solspace\Freeform\Console\Commands\FreeformConvertHandlesCommand;
use Solspace\Freeform\Console\Commands\PurgeNotificationLogsCommand;
use Solspace\Freeform\Console\Commands\PurgeRepliesCommand;
use Solspace\Freeform\Console\Commands\PurgeSpamCommand;
use Solspace\Freeform\Console\Commands\PurgeSubmissionsCommand;
use Solspace\Freeform\Console\Commands\PurgeUnfinalizedAssetsCommand;
use Solspace\Freeform\Console\Commands\SubmissionsFixTableNamesCommand;
use Solspace\Freeform\Console\Commands\SubmissionsFixTitlesCommand;
use Solspace\Freeform\Console\Commands\SubmissionsGenerateCommand;
use Solspace\Freeform\Console\Commands\SubmissionsReindexCommand;
use Solspace\Freeform\Console\Commands\SubmissionsResaveCommand;
use Solspace\Freeform\Elements\Db\SubmissionQuery;
use Solspace\Freeform\Elements\SpamSubmission;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\Assets\RegisterEditAssetsEvent;
use Solspace\Freeform\Events\Assets\RegisterIndexAssetsEvent;
use Solspace\Freeform\Events\Forms\AfterAsyncSpamValidationEvent;
use Solspace\Freeform\Events\Forms\CollectScriptsEvent;
use Solspace\Freeform\Events\Forms\RenderAfterClosingTagEvent;
use Solspace\Freeform\Events\Freeform\RegisterCpSubnavItemsEvent;
use Solspace\Freeform\Events\Submissions\AfterSubmitEvent as SubmissionAfterSubmitEvent;
use Solspace\Freeform\Events\Submissions\SubmitEvent;
use Solspace\Freeform\Fields\Implementations\CheckboxesField;
use Solspace\Freeform\Fields\Implementations\CheckboxField;
use Solspace\Freeform\Fields\Implementations\DropdownField;
use Solspace\Freeform\Fields\Implementations\EmailField;
use Solspace\Freeform\Fields\Implementations\FileUploadField;
use Solspace\Freeform\Fields\Implementations\HiddenField;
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
use Solspace\Freeform\Fields\Implementations\Pro\InvisibleField;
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
use Solspace\Freeform\Fields\Implementations\Pro\WebsiteField;
use Solspace\Freeform\Fields\Implementations\RadiosField;
use Solspace\Freeform\Fields\Implementations\TextareaField;
use Solspace\Freeform\Fields\Implementations\TextField;
use Solspace\Freeform\FieldTypes\FormFieldType;
use Solspace\Freeform\FieldTypes\SubmissionFieldType;
use Solspace\Freeform\Library\Bundles\BundleLoader;
use Solspace\Freeform\Library\Compatibility\Craft6PluginTrait;
use Solspace\Freeform\Library\Compatibility\FreeformMigrator;
use Solspace\Freeform\Library\Compatibility\YiiComponentPluginTrait;
use Solspace\Freeform\Library\Cp\ControlPanelIconSet;
use Solspace\Freeform\Library\Cp\NativeClientScreen;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\EditionHelper;
use Solspace\Freeform\Library\Helpers\SearchHelper;
use Solspace\Freeform\Library\Migrations\CraftFieldSettingsUpgrade;
use Solspace\Freeform\Library\Resources\PaymentsLegacyAsset;
use Solspace\Freeform\Library\Resources\SoftAssetRegistrar;
use Solspace\Freeform\Library\Serialization\FreeformSerializer;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Models\StatusModel;
use Solspace\Freeform\Notifications\Types\Conditional\NotificationRuleTransformer;
use Solspace\Freeform\Records\FieldTypeGroupRecord;
use Solspace\Freeform\Records\SoftFieldTypeGroupRecord;
use Solspace\Freeform\Records\SoftStatusRecord;
use Solspace\Freeform\Records\StatusRecord;
use Solspace\Freeform\Services\ActivityService;
use Solspace\Freeform\Services\Ai\AiService;
use Solspace\Freeform\Services\ChartsService;
use Solspace\Freeform\Services\ClientAssetsService;
use Solspace\Freeform\Services\DiagnosticsService;
use Solspace\Freeform\Services\ErrorNotificationsService;
use Solspace\Freeform\Services\ExportService;
use Solspace\Freeform\Services\FilesService;
use Solspace\Freeform\Services\Form\LayoutsService;
use Solspace\Freeform\Services\Form\SubmitService;
use Solspace\Freeform\Services\Form\TranslationsService;
use Solspace\Freeform\Services\Form\TypesService;
use Solspace\Freeform\Services\FormGenerationService;
use Solspace\Freeform\Services\FormGroupsService;
use Solspace\Freeform\Services\FormIconService;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\Integrations\CrmService;
use Solspace\Freeform\Services\Integrations\EmailMarketingService;
use Solspace\Freeform\Services\Integrations\IntegrationsService;
use Solspace\Freeform\Services\IntegrationsQueueService;
use Solspace\Freeform\Services\LockService;
use Solspace\Freeform\Services\LoggerService;
use Solspace\Freeform\Services\MailerService;
use Solspace\Freeform\Services\NotesService;
use Solspace\Freeform\Services\Notifications\NotificationWrappersService;
use Solspace\Freeform\Services\NotificationsService;
use Solspace\Freeform\Services\Pro\DigestService;
use Solspace\Freeform\Services\Pro\ExportNotificationsService;
use Solspace\Freeform\Services\Pro\ExportProfilesService;
use Solspace\Freeform\Services\Pro\WidgetsService;
use Solspace\Freeform\Services\RelationsService;
use Solspace\Freeform\Services\SettingsService;
use Solspace\Freeform\Services\SpamSubmissionsService;
use Solspace\Freeform\Services\StatusesService;
use Solspace\Freeform\Services\SubmissionsService;
use Solspace\Freeform\Services\SubmissionUndoService;
use Solspace\Freeform\Services\SummaryService;
use Solspace\Freeform\Twig\Extensions\FreeformGlobalsExtension;
use Solspace\Freeform\Twig\Filters\FreeformTwigFilters;
use Solspace\Freeform\Twig\Filters\ImplementsClassFilter;
use Solspace\Freeform\Variables\FreeformBannersVariable;
use Solspace\Freeform\Variables\FreeformServicesVariable;
use Solspace\Freeform\Variables\FreeformSubmissionsVariable;
use Solspace\Freeform\Variables\FreeformVariable;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Serializer\Serializer;

/**
 * Class Plugin.
 *
 * @property CrmService                  $crm
 * @property FilesService                $files
 * @property FormsService                $forms
 * @property FormIconService             $formIcons
 * @property FormGroupsService           $formGroups
 * @property LayoutsService              $formLayouts
 * @property MailerService               $mailer
 * @property EmailMarketingService       $emailMarketing
 * @property NotesService                $notes
 * @property NotificationsService        $notifications
 * @property NotificationWrappersService $notificationWrappers
 * @property SettingsService             $settings
 * @property StatusesService             $statuses
 * @property SubmissionsService          $submissions
 * @property SubmissionUndoService       $submissionUndo
 * @property SubmitService               $submit
 * @property SpamSubmissionsService      $spamSubmissions
 * @property LoggerService               $logger
 * @property IntegrationsService         $integrations
 * @property IntegrationsQueueService    $integrationsQueue
 * @property ChartsService               $charts
 * @property ClientAssetsService         $clientAssets
 * @property WidgetsService              $widgets
 * @property ExportService               $export
 * @property ExportProfilesService       $exportProfiles
 * @property ExportNotificationsService  $exportNotifications
 * @property ErrorNotificationsService   $errorNotifications
 * @property RelationsService            $relations
 * @property DigestService               $digest
 * @property SummaryService              $summary
 * @property LockService                 $lock
 * @property AiService                   $ai
 * @property FormGenerationService       $formGeneration
 * @property DiagnosticsService          $diagnostics
 * @property TypesService                $formTypes
 * @property TranslationsService         $translations
 */
class Freeform extends Plugin
{
    use Craft6PluginTrait;
    use YiiComponentPluginTrait;

    public const TRANSLATION_CATEGORY = 'freeform';

    public const VIEW_FORMS = 'forms';
    public const VIEW_SUBMISSIONS = 'submissions';
    public const VIEW_NOTIFICATIONS = 'notifications';
    public const VIEW_SETTINGS = 'settings';
    public const VIEW_EXPORT_PROFILES = 'export-profiles';

    public const EDITION_EXPRESS = 'express';
    public const EDITION_LITE = 'lite';
    public const EDITION_PRO = 'pro';

    public const PERMISSIONS_HELP_LINK = 'https://docs.solspace.com/craft/freeform/v5/configuration/demo-templates/';

    public const PERMISSION_FORMS_ACCESS = 'freeform-formsAccess';
    public const PERMISSION_FORMS_CREATE = 'freeform-formsCreate';
    public const PERMISSION_FORMS_DELETE = 'freeform-formsDelete';
    public const PERMISSION_FORMS_MANAGE = 'freeform-formsManage';
    public const PERMISSION_FORMS_MANAGE_HEADLESS_ACCESS = 'freeform-formsManageHeadlessAccess';
    public const PERMISSION_FORMS_MANAGE_INDIVIDUAL = 'freeform-formsManageIndividual';
    public const PERMISSION_MANAGE_PERMISSIONS = 'freeform-managePermissions';
    public const PERMISSION_SETTINGS_ACCESS = 'freeform-settingsAccess';
    public const PERMISSION_LIMITED_USERS = 'freeform-limitedUsers';
    public const PERMISSION_SUBMISSIONS_ACCESS = 'freeform-submissionsAccess';
    public const PERMISSION_SUBMISSIONS_READ = 'freeform-submissionsRead';
    public const PERMISSION_SUBMISSIONS_READ_INDIVIDUAL = 'freeform-submissionsReadIndividual';
    public const PERMISSION_SUBMISSIONS_MANAGE = 'freeform-submissionsManage';
    public const PERMISSION_SUBMISSIONS_MANAGE_INDIVIDUAL = 'freeform-submissionsManageIndividual';
    public const PERMISSION_SUBMISSIONS_REPLY = 'freeform-submissionsReply';
    public const PERMISSION_INTEGRATIONS_ACCESS = 'freeform-integrationsAccess';
    public const PERMISSION_INTEGRATIONS_MANAGE = 'freeform-integrationsManage';
    public const PERMISSION_NOTIFICATIONS_ACCESS = 'freeform-notificationsAccess';
    public const PERMISSION_NOTIFICATIONS_MANAGE = 'freeform-notificationsManage';
    public const PERMISSION_PDF_TEMPLATES_ACCESS = 'freeform-pdfTemplatesAccess';
    public const PERMISSION_PDF_TEMPLATES_MANAGE = 'freeform-pdfTemplatesManage';
    public const PERMISSION_ERROR_LOG_ACCESS = 'freeform-errorLogAccess';
    public const PERMISSION_ERROR_LOG_MANAGE = 'freeform-errorLogManage';
    public const PERMISSION_ACTIVITY_ACCESS = 'freeform-activityAccess';
    public const PERMISSION_ACTIVITY_MANAGE = 'freeform-activityManage';
    public const PERMISSION_ACCESS_QUICK_EXPORT = 'freeform-access-quick-export';
    public const PERMISSION_EXPORT_PROFILES_ACCESS = 'freeform-pro-exportProfilesAccess';
    public const PERMISSION_EXPORT_PROFILES_MANAGE = 'freeform-pro-exportProfilesManage';
    public const PERMISSION_EXPORT_NOTIFICATIONS_ACCESS = 'freeform-pro-exportNotificationsAccess';
    public const PERMISSION_EXPORT_NOTIFICATIONS_MANAGE = 'freeform-pro-exportNotificationsManage';

    /** @deprecated Use the separate data import, data export, and form merge permissions. */
    public const PERMISSION_EXPORT_DATA_UTILITY_ACCESS = 'freeform-pro-exportDataUtilityAccess';
    public const PERMISSION_DATA_IMPORT = 'freeform-pro-dataImport';
    public const PERMISSION_DATA_EXPORT = 'freeform-pro-dataExport';
    public const PERMISSION_FORM_MERGE = 'freeform-pro-formMerge';
    public const PERMISSION_AB_ACCESS = 'freeform-pro-abAccess';
    public const PERMISSION_AB_MANAGE = 'freeform-pro-abManage';

    public const EVENT_REGISTER_SUBNAV_ITEMS = 'registerSubnavItems';

    public string $schemaVersion = '';

    public bool $hasCpSettings = true;
    public bool $hasReadOnlyCpSettings = true;

    /** @var array<string, class-string> */
    public array $controllerMap = [];

    public ?string $controllerNamespace = null;

    /** @var class-string[] */
    protected array $elementTypes = [
        Submission::class,
        SpamSubmission::class,
    ];

    /**
     * Craft console commands ({@see HasCommands}).
     *
     * @var list<class-string<Command>>
     */
    protected array $commands = [
        PurgeSubmissionsCommand::class,
        PurgeSpamCommand::class,
        PurgeRepliesCommand::class,
        PurgeUnfinalizedAssetsCommand::class,
        PurgeNotificationLogsCommand::class,
        SubmissionsGenerateCommand::class,
        SubmissionsFixTitlesCommand::class,
        SubmissionsFixTableNamesCommand::class,
        SubmissionsResaveCommand::class,
        SubmissionsReindexCommand::class,
        DatabaseRepairForeignKeysCommand::class,
        DatabaseDeleteOrphansCommand::class,
        DatabaseCheckIntegrityCommand::class,
        ExportNotificationsRunCommand::class,
        FormsSitesCommand::class,
        FreeformConvertHandlesCommand::class,
        ConvertLegacyQueueJobsCommand::class,
    ];

    /**
     * Site template namespaces ({@see HasViews}).
     * Yii `View::getSiteTemplateRoots()` reads the same registry.
     *
     * @var array<string, string|string[]>
     */
    protected array $siteTemplateRoots = [
        'freeform-embed' => __DIR__.'/Bundles/Routing/Templates',
    ];

    private bool $freeformApplicationBooted = false;

    public function getMigrationPath(): string
    {
        return $this->getMigrationsPath();
    }

    #[\Override]
    public function getMigrationsPath(): string
    {
        return \dirname(__DIR__).'/migrations';
    }

    /**
     * @return Freeform|Plugin
     */
    public static function getInstance(): self
    {
        if (app()->bound(static::class)) {
            return app(static::class);
        }

        return parent::getInstance();
    }

    #[\Override]
    public static function create(array $config): PluginInterface
    {
        if (app()->bound(static::class)) {
            /** @var self $plugin */
            $plugin = app(static::class);

            foreach ($config as $key => $value) {
                if ('settings' === $key) {
                    $plugin->setSettings($value);

                    continue;
                }

                if (property_exists($plugin, $key)) {
                    $plugin->{$key} = $value;
                }
            }

            return $plugin;
        }

        return parent::create($config);
    }

    public static function isLocked(string $key, int $seconds): bool
    {
        return self::getInstance()->lock->isLocked($key, $seconds);
    }

    public static function isLockedWithGuard(string $cacheKey, string $mutexKey, int $seconds): bool
    {
        return self::getInstance()->lock->isLockedWithGuard($cacheKey, $mutexKey, $seconds);
    }

    public static function editions(): array
    {
        return [
            self::EDITION_EXPRESS,
            self::EDITION_LITE,
            self::EDITION_PRO,
        ];
    }

    public static function t(string $message, array $params = [], ?string $language = null): string
    {
        return \CraftCms\Cms\t($message, $params, self::TRANSLATION_CATEGORY, $language);
    }

    public function isPro(): bool
    {
        return self::EDITION_PRO === $this->edition;
    }

    public function getVersion(): string
    {
        return $this->version;
    }

    #[\Override]
    public function createInstallMigration(): ?object
    {
        $migration = parent::createInstallMigration();

        return $migration !== null ? $this->wrapCraftMigrationObject($migration) : null;
    }

    #[\Override]
    public function register(): void
    {
        $this->app->instance(static::class, $this);

        if (!$this->app->bound(FreeformMigrator::class)) {
            $this->app
                ->when(FreeformMigrator::class)
                ->needs(MigrationRepositoryInterface::class)
                ->give(fn () => $this->app->make(MigrationRepository::class, [
                    'table' => Table::MIGRATIONS,
                ]))
            ;

            $this->app->singleton(FreeformMigrator::class, FreeformMigrator::class);
        }
    }

    public function boot(): void
    {
        SoftEvent::listen(MigrationStarted::class, [CraftFieldSettingsUpgrade::class, 'normalize']);
        $this->bootFreeformApplication();
        SoftEvent::listen(RouteMatched::class, [NativeClientScreen::class, 'registerPage']);

        $permissionPath = \CraftCms\Cms\ProjectConfig\ProjectConfig::PATH_USER_GROUPS.'.{uid}.permissions';
        ProjectConfig::onAdd($permissionPath, [DataUtilityPermissionUpgrade::class, 'applyGroupConfig']);
        ProjectConfig::onUpdate($permissionPath, [DataUtilityPermissionUpgrade::class, 'applyGroupConfig']);
        $this->app->make(IconSets::class)->defer(fn (IconSets $sets) => $sets->register(new ControlPanelIconSet($this->formIcons)));
    }

    public function getCpNavItem(): array|NavItem|null
    {
        $navItem = parent::getCpNavItem();

        if (!$navItem) {
            return null;
        }

        if (!$navItem instanceof NavItem) {
            $navItem = new NavItem($navItem);
        }

        $event = new RegisterCpSubnavItemsEvent($navItem, []);
        app(FreeformDispatcher::class)->dispatch($event);

        $navItem = $event->getNav();
        $icon = $this->getControlPanelIcon();
        $navItem->iconSvg = Icons::svg($icon);
        $navItem->icon = is_file($icon) ? null : $icon;
        $navItem->subnav = $this->convertSubnavToNavItems($event->getSubnavItems());

        return $navItem;
    }

    public function getControlPanelIcon(): string
    {
        $icon = $this->getSettings()?->controlPanelIcon;
        if ($this->isPro() && $icon && $this->formIcons->getSvg($icon)) {
            return $icon;
        }

        return __DIR__.'/icon-mask.svg';
    }

    public function beforeUninstall(): void
    {
        $this->deleteAllSubmissionElements();
        $this->dropSubmissionContentTables();
        $this->cleanupDemoTemplates();
        $this->cleanupProjectConfig();
        $this->cleanupUserPermissions();
        $this->cleanupWidgets();
    }

    public function edition(): EditionHelper
    {
        static $helper;

        if (null === $helper) {
            $helper = new EditionHelper(
                $this->edition,
                [
                    self::EDITION_EXPRESS,
                    self::EDITION_LITE,
                    self::EDITION_PRO,
                ]
            );
        }

        return $helper;
    }

    public function beforeInstall(): void
    {
        parent::beforeInstall();

        $schemaVersion = ProjectConfig::get('plugins.freeform.extra.schemaVersion')
            ?? Plugins::getComposerPluginInfo('freeform')['schemaVersion']
            ?? null;

        if (null !== $schemaVersion) {
            $this->schemaVersion ??= $schemaVersion;
        }

        if ($this->isPro() && null === ProjectConfig::get('plugins.freeform')) {
            SoftEvent::listen(PluginInstalled::class, function (PluginInstalled $event): void {
                if ($event->plugin === $this) {
                    ProjectConfig::set('plugins.freeform.settings.allowEmailResponses', true, 'Enable optional submission replies for a new Freeform Pro installation');
                    $this->getSettings()->allowEmailResponses = true;
                }
            });
        }
    }

    /**
     * On install - insert default statuses & groups.
     */
    public function afterInstall(): void
    {
        $softStatus = StatusRecord::softAvailable();
        foreach ([
            ['Pending', 'pending', 1],
            ['Open', 'open', 2],
            ['Closed', 'closed', 3],
        ] as [$name, $handle, $sortOrder]) {
            $status = $softStatus ? SoftStatusRecord::create() : StatusRecord::create();
            $status->name = $name;
            $status->handle = $handle;
            $status->color = StatusModel::DEFAULT_COLORS[$handle];
            $status->sortOrder = $sortOrder;
            $status->save();
        }

        $softGroup = FieldTypeGroupRecord::softAvailable();
        foreach ([
            ['Text', '#007add', [
                TextField::class,
                TextareaField::class,
                EmailField::class,
                NumberField::class,
                PhoneField::class,
                DatetimeField::class,
                WebsiteField::class,
                RegexField::class,
            ]],
            ['Options', '#9013fe', [
                DropdownField::class,
                MultipleSelectField::class,
                CheckboxField::class,
                CheckboxesField::class,
                RadiosField::class,
                OpinionScaleField::class,
                RangeField::class,
                RatingField::class,
                CardsField::class,
            ]],
            ['Files', '#f5a623', [
                FileUploadField::class,
                FileDragAndDropField::class,
            ]],
            ['Special', '#5d9901', [
                GroupField::class,
                RepeaterField::class,
                TableField::class,
                ConfirmationField::class,
                PasswordField::class,
                CalculationField::class,
                SignatureField::class,
                SummaryField::class,
                LocationField::class,
            ]],
            ['Content', '#000000', [
                HtmlField::class,
                RichTextField::class,
                ImageField::class,
            ]],
            ['Hidden', '#9b9b9b', [
                HiddenField::class,
                InvisibleField::class,
            ]],
        ] as [$label, $color, $types]) {
            $group = $softGroup ? new SoftFieldTypeGroupRecord() : new FieldTypeGroupRecord();
            $group->label = $label;
            $group->color = $color;
            $group->types = $types;
            $group->save();
        }
    }

    public function getSettingsResponse(): RedirectResponse
    {
        return new RedirectResponse(Url::cpUrl('freeform/settings'));
    }

    public function getReadOnlySettingsResponse(): RedirectResponse
    {
        return $this->getSettingsResponse();
    }

    protected function getPermissions(): array
    {
        return app(PermissionsBundle::class)->getPermissions();
    }

    protected static function createSettings(): Settings
    {
        return new Settings();
    }

    /**
     * @param array<string, array<string, mixed>|NavItem> $items
     *
     * @return list<NavItem>
     */
    private function convertSubnavToNavItems(array $items): array
    {
        $result = [];

        foreach ($items as $item) {
            if ($item instanceof NavItem) {
                if (\is_array($item->subnav)) {
                    $item->subnav = $this->convertSubnavToNavItems($item->subnav);
                }

                $result[] = $item;

                continue;
            }

            if (isset($item['sel'])) {
                $item['selected'] = (bool) $item['sel'];
                unset($item['sel']);
            }

            if (isset($item['subnav']) && \is_array($item['subnav'])) {
                $item['subnav'] = $this->convertSubnavToNavItems($item['subnav']);
            }

            // Native navigation is JSON consumed by Vue. Associative keys turn
            // subnav into an object, which the native renderer ignores.
            $item['badgeCount'] = (int) ($item['badgeCount'] ?? 0);
            $result[] = new NavItem($item);
        }

        return $result;
    }

    private function bootFreeformApplication(): void
    {
        if ($this->freeformApplicationBooted) {
            return;
        }

        $this->freeformApplicationBooted = true;

        Aliases::set('@freeform', __DIR__);
        Aliases::set('@freeform-resources', __DIR__.'/Resources');
        Aliases::set('@freeform-scripts', __DIR__.'/Resources/js/scripts');
        Aliases::set('@freeform-styles', __DIR__.'/Resources/css');
        Aliases::set('@freeform-formatting-templates', __DIR__.'/templates/_templates/formatting');

        // TODO: refactor these into separate bundles
        $this->initControllerMap();
        $this->initContainerItems();
        $this->initServices();
        $this->initTwigVariables();
        $this->initFieldTypes();
        $this->initEventListeners();
        $this->initPaymentAssets();
        $this->initBundles();
        McpRegistration::register();

        $settings = $this->getSettings();
        $pluginName = trim((string) ($settings->pluginName ?? ''));

        $this->name = $this->isPro() && '' !== $pluginName
            ? $pluginName
            : 'Freeform';

        $this->registerFreeformCpTemplateRoots();
        $this->registerFreeformYiiApplicationModule();
    }

    private function deleteAllSubmissionElements(): void
    {
        $elementIds = DB::table('elements')
            ->whereIn('type', [Submission::class, SpamSubmission::class])
            ->pluck('id')
            ->all()
        ;

        if (empty($elementIds)) {
            return;
        }

        foreach (array_chunk($elementIds, 500) as $chunk) {
            DB::table('freeform_submissions')->whereIn('id', $chunk)->delete();
            DB::table('searchindex')->whereIn('elementId', $chunk)->delete();
            DB::table('elements')->whereIn('id', $chunk)->delete();
        }
    }

    private function dropSubmissionContentTables(): void
    {
        foreach ($this->forms->getResolvedForms() as $form) {
            $table = Submission::getContentTableName($form);
            $table = str_replace(['{{%', '}}'], ['', ''], $table);
            Schema::dropIfExists($table);
        }
    }

    private function cleanupDemoTemplates(): void
    {
        $prefixes = ['freeform-demo'];

        foreach (ProjectConfig::get('routes') ?? [] as $route) {
            $template = $route['template'] ?? '';

            if (str_contains($template, 'freeform')) {
                $segment = explode('/', ltrim($template, '/'))[0];
                if ($segment) {
                    $prefixes[] = $segment;
                }
            }
        }

        $filesystem = new Filesystem();
        $templatesPath = rtrim((string) Path::siteTemplates(), '/');
        $webRoot = rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/');

        foreach (array_unique($prefixes) as $prefix) {
            $templateDirectory = $templatesPath.'/'.$prefix;
            if ($filesystem->exists($templateDirectory)) {
                $filesystem->remove($templateDirectory);
            }

            if ($webRoot) {
                $assetsDirectory = $webRoot.'/assets/'.$prefix;
                if ($filesystem->exists($assetsDirectory)) {
                    $filesystem->remove($assetsDirectory);
                }
            }
        }
    }

    private function cleanupProjectConfig(): void
    {
        ProjectConfig::remove('plugins.freeform');

        ProjectConfig::remove('elementSources.'.Submission::class);

        $routes = ProjectConfig::get('routes') ?? [];
        foreach ($routes as $uid => $route) {
            $template = $route['template'] ?? '';

            if (str_contains($template, 'freeform')) {
                ProjectConfig::remove('routes.'.$uid);
            }
        }

        $this->cleanupGraphQlSchemaScopes();
        $this->cleanupUserGroupPermissions();
    }

    private function cleanupGraphQlSchemaScopes(): void
    {
        $schemas = ProjectConfig::get('graphql.schemas') ?? [];

        foreach ($schemas as $uid => $schema) {
            $scope = $schema['scope'] ?? [];

            $filteredScope = array_values(array_filter(
                $scope,
                static fn (string $item) => !str_starts_with($item, 'freeformForms.') && !str_starts_with($item, 'freeformSubmissions.')
            ));

            if (\count($filteredScope) !== \count($scope)) {
                ProjectConfig::set("graphql.schemas.{$uid}.scope", $filteredScope);
            }
        }
    }

    private function cleanupUserGroupPermissions(): void
    {
        $groups = ProjectConfig::get('users.groups') ?? [];

        foreach ($groups as $uid => $group) {
            $permissions = $group['permissions'] ?? [];

            $filteredPermissions = array_values(array_filter(
                $permissions,
                static fn (string $permission) => !str_contains($permission, 'freeform'),
            ));

            if (\count($filteredPermissions) !== \count($permissions)) {
                ProjectConfig::set("users.groups.{$uid}.permissions", $filteredPermissions);
            }
        }
    }

    private function cleanupUserPermissions(): void
    {
        $permissionIds = DB::table('userpermissions')
            ->where('name', 'like', '%freeform%')
            ->pluck('id')
            ->all()
        ;

        if (empty($permissionIds)) {
            return;
        }

        DB::table('userpermissions_usergroups')->whereIn('permissionId', $permissionIds)->delete();
        DB::table('userpermissions_users')->whereIn('permissionId', $permissionIds)->delete();
        DB::table('userpermissions')->whereIn('id', $permissionIds)->delete();
    }

    private function cleanupWidgets(): void
    {
        $widgetIds = DB::table('widgets')
            ->where('type', 'like', 'Solspace\\\Freeform\\\%')
            ->pluck('id')
            ->all()
        ;

        if (empty($widgetIds)) {
            return;
        }

        DB::table('widgets')->whereIn('id', $widgetIds)->delete();
    }

    private function initControllerMap(): void
    {
        if (app()->runningInConsole()) {
            $this->controllerNamespace = 'Solspace\Freeform\Commands';
        } else {
            $this->controllerNamespace = 'Solspace\Freeform\controllers';
        }
    }

    private function initServices(): void
    {
        $this->setComponents(
            [
                'charts' => ChartsService::class,
                'clientAssets' => ClientAssetsService::class,
                'crm' => CrmService::class,
                'diagnostics' => DiagnosticsService::class,
                'digest' => DigestService::class,
                'ai' => AiService::class,
                'formGeneration' => FormGenerationService::class,
                'emailMarketing' => EmailMarketingService::class,
                'export' => ExportService::class,
                'exportNotifications' => ExportNotificationsService::class,
                'errorNotifications' => ErrorNotificationsService::class,
                'exportProfiles' => ExportProfilesService::class,
                'files' => FilesService::class,
                'formLayouts' => LayoutsService::class,
                'forms' => FormsService::class,
                'formIcons' => FormIconService::class,
                'formTypes' => TypesService::class,
                'formGroups' => FormGroupsService::class,
                'integrations' => IntegrationsService::class,
                'integrationsQueue' => IntegrationsQueueService::class,
                'lock' => LockService::class,
                'logger' => LoggerService::class,
                'activity' => ActivityService::class,
                'mailer' => MailerService::class,
                'notes' => NotesService::class,
                'notifications' => NotificationsService::class,
                'notificationWrappers' => NotificationWrappersService::class,
                'relations' => RelationsService::class,
                'settings' => SettingsService::class,
                'spamSubmissions' => SpamSubmissionsService::class,
                'statuses' => StatusesService::class,
                'submissions' => SubmissionsService::class,
                'submissionUndo' => SubmissionUndoService::class,
                'submit' => SubmitService::class,
                'summary' => SummaryService::class,
                'translations' => TranslationsService::class,
                'widgets' => WidgetsService::class,
            ]
        );
    }

    // TODO: move into a feature bundle
    private function initTwigVariables(): void
    {
        // CraftVariable macros.
        // Yii adapter CraftVariable::__get falls through to these macros.
        SoftCraftVariable::macro('freeform', static fn () => new FreeformVariable());
        SoftCraftVariable::macro('freeformServices', static fn () => new FreeformServicesVariable());
        SoftCraftVariable::macro('freeformBanners', static fn () => new FreeformBannersVariable());
        if (!app()->runningInConsole() && request()->isCpRequest()) {
            SoftCraftVariable::macro('freeformSubmissions', static fn () => new FreeformSubmissionsVariable());
        }

        $twig = app(Twig::class);
        $twig->registerExtension(new FreeformTwigFilters());
        $twig->registerExtension(new ImplementsClassFilter());
        $twig->registerExtension(new FreeformGlobalsExtension());
    }

    // TODO: move into a feature bundle
    private function initFieldTypes(): void
    {
        if ($this->edition()->isBelow(self::EDITION_LITE)) {
            return;
        }

        // FieldTypes registry.
        // Yii Fields reconciles against FieldTypes via TypeRegistryCompatibility.
        app(FieldTypes::class)->register(FormFieldType::class, SubmissionFieldType::class);
    }

    // TODO: move into a feature bundle
    private function initEventListeners(): void
    {
        $dispatcher = app(FreeformDispatcher::class);
        $dispatcher->listen(RenderAfterClosingTagEvent::class, [$this->forms, 'addFormPluginScripts']);
        $dispatcher->listen(CollectScriptsEvent::class, [$this->forms, 'collectScripts']);
        $dispatcher->listen(SubmissionAfterSubmitEvent::class, [$this->relations, 'relate']);
        $dispatcher->listen(
            AfterAsyncSpamValidationEvent::class,
            function (AfterAsyncSpamValidationEvent $event) {
                $submission = $event->getSubmission();
                if (!$submission) {
                    return;
                }

                $this->relations->relate(
                    new SubmitEvent($event->getForm(), $submission)
                );
            }
        );

        SoftEvent::listen(
            SiteSaved::class,
            static function (SiteSaved $event) {
                if ($event->site->primary && null !== $event->oldPrimarySiteId && (int) $event->site->id !== (int) $event->oldPrimarySiteId) {
                    $oldId = $event->oldPrimarySiteId;
                    $newId = $event->site->id;

                    $ids = DB::table('elements')
                        ->where('type', Submission::class)
                        ->pluck('id')
                        ->all()
                    ;

                    DB::table('elements_sites')
                        ->where('siteId', $oldId)
                        ->whereIn('elementId', $ids)
                        ->update(['siteId' => $newId])
                    ;

                    if (version_compare(Cms::version(), '5.0.0', '<')) {
                        DB::table('content')
                            ->where('siteId', $oldId)
                            ->whereIn('elementId', $ids)
                            ->update(['siteId' => $newId])
                        ;
                    }
                }
            }
        );

        SoftEvent::listen(
            SearchStarting::class,
            static function (SearchStarting $event) {
                if ($event->elementQuery instanceof SubmissionQuery) {
                    SearchHelper::adjustSearchQuery($event->query);
                }
            }
        );

        SoftEvent::listen(
            KeywordsIndexing::class,
            static function (KeywordsIndexing $event) {
                if ($event->element instanceof Submission) {
                    SearchHelper::alignSearchableAttributes($event);
                }
            }
        );
    }

    // TODO: move into a feature bundle
    private function initPaymentAssets(): void
    {
        if (!$this->isPro()) {
            return;
        }

        $dispatcher = app(FreeformDispatcher::class);
        $dispatcher->listen(
            RegisterIndexAssetsEvent::class,
            static function () {
                SoftAssetRegistrar::register(PaymentsLegacyAsset::class);
            }
        );
        $dispatcher->listen(
            RegisterEditAssetsEvent::class,
            static function () {
                SoftAssetRegistrar::register(PaymentsLegacyAsset::class);
            }
        );
    }

    private function initContainerItems(): void
    {
        app()->singleton(Serializer::class, static fn () => new FreeformSerializer());

        foreach ([
            FieldProvider::class,
            FormUserProvider::class,
            PropertyProvider::class,
            RuleProvider::class,
            TranslationProvider::class,
            NotificationTemplateProvider::class,
            NotificationRuleProvider::class,
            NotificationTemplateTransformer::class,
            NotificationRuleTransformer::class,
            FormsService::class,
            IntegrationsService::class,
        ] as $class) {
            app()->singleton($class);
        }
    }

    private function initBundles(): void
    {
        BundleLoader::loadBundles(__DIR__.'/Bundles');
        // Laravel singleton (not Yii setSingleton).
        if (!app()->bound(FormsService::class)) {
            app()->singleton(FormsService::class);
        }
        if (!app()->bound(IntegrationsService::class)) {
            app()->singleton(IntegrationsService::class);
        }
    }
}
