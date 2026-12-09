<?php

namespace Solspace\Freeform\Library\Compatibility;

use Solspace\Freeform\Freeform;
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
use Solspace\Freeform\Services\PreflightService;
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

/**
 * Yii component id → service class map.
 *
 * Used to register the legacy Yii module components and mirror them as Laravel
 * container singletons. Do not add new services only
 * to {@see Freeform::initServices()} — update this map.
 */
final class FreeformServiceMap
{
    /**
     * @return array<string, class-string>
     */
    public static function components(): array
    {
        return [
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
            'preflight' => PreflightService::class,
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
        ];
    }

    public static function classFor(string $id): ?string
    {
        return self::components()[$id] ?? null;
    }

    public static function idFor(string $class): ?string
    {
        $id = array_search($class, self::components(), true);

        return false === $id ? null : $id;
    }
}
