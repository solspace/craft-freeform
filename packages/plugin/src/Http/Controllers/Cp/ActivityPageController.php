<?php

namespace Solspace\Freeform\Http\Controllers\Cp;

use CraftCms\Cms\Http\Responses\CpScreenResponse;
use CraftCms\Cms\Support\Facades\I18N;
use CraftCms\Cms\Support\Flash;
use CraftCms\Cms\Support\Url;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\AuthorizesFreeformRequests;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Http\Controllers\Cp\Concerns\RendersCpTemplates;
use Solspace\Freeform\Jobs\FreeformQueueHandler;
use Solspace\Freeform\Jobs\PurgeActivityJob;
use Solspace\Freeform\Library\Activity\ActivityExamples;
use Solspace\Freeform\Library\Activity\ActivityExport;
use Solspace\Freeform\Library\Activity\ActivityFeed;
use Solspace\Freeform\Library\Activity\ActivityInput;
use Solspace\Freeform\Library\Activity\ActivityPolicy;
use Solspace\Freeform\Library\Activity\ActivityPresentation;
use Solspace\Freeform\Library\Activity\ActivityQuery;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Resources\ActivityLegacyAsset;
use Solspace\Freeform\Library\Resources\Craft6CpLegacyAsset;
use Solspace\Freeform\Library\Resources\SettingsCardsLegacyAsset;
use Solspace\Freeform\Library\Resources\SoftAssetRegistrar;
use Solspace\Freeform\Records\FormRecord;
use Solspace\Freeform\Services\ActivityService;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\SettingsService;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Native Craft 6 CP: Activity Log + Logging settings.
 *
 * Port of Yii `ActivityController`. assets via {@see SoftAssetRegistrar}.
 */
final class ActivityPageController
{
    use AuthorizesFreeformRequests;
    use ReadsRequestBody;
    use RendersCpTemplates;
    use RespondsWithSerializedJson;

    /** @var array<int, string> */
    private array $integrationNames = [];

    /** @var array<int, string> */
    private array $notificationNames = [];

    /** @var array<int, true> */
    private array $resolvedIntegrations = [];

    /** @var array<int, true> */
    private array $resolvedNotifications = [];

    public function __construct(
        private readonly SettingsService $settings,
        private readonly FormsService $forms,
    ) {}

    public function badge(): JsonResponse
    {
        $this->requireActivityAccess();

        $count = 0;
        if ($this->settings->getSettingsModel()->isActivityLoggingEnabled()) {
            $activity = Freeform::getInstance()->activity;
            $count = $activity->getErrorCount() + $activity->getOperationalWarningCount();
        }

        return $this->jsonPayload([
            'count' => $count,
            'formattedCount' => I18N::getFormatter()->asInteger($count),
            'label' => \CraftCms\Cms\t('{num, number} {num, plural, =1{notification} other{notifications}}', ['num' => $count], 'app'),
        ]);
    }

    public function index(Request $request): CpScreenResponse|Response
    {
        $this->requireActivityAccess();
        SoftAssetRegistrar::register(Craft6CpLegacyAsset::class, ActivityLegacyAsset::class);

        $resultsOnly = '1' === $request->header('X-Freeform-Activity-Results');
        $settings = $this->settings->getSettingsModel();

        try {
            $filters = ActivityInput::filters($request->query());
            $before = ActivityInput::id($request->query('before', 0));
            $after = ActivityInput::id($request->query('after', 0));
            if ($before && $after) {
                throw new \InvalidArgumentException('Invalid activity cursor.');
            }
            $pageNumber = ($before || $after) ? max(1, ActivityInput::id($request->query('page', $before ? 2 : 1))) : 1;
            $selectedId = ActivityInput::id($request->query('eventId', 0));
            $view = $request->query('view', 'submissions');
            if (!\is_string($view) || !\in_array($view, ['submissions', 'events'], true)) {
                throw new \InvalidArgumentException('Invalid activity view.');
            }
            $filters['view'] = $view;
        } catch (\InvalidArgumentException $exception) {
            throw new BadRequestHttpException($exception->getMessage());
        }

        $rows = $timeline = [];
        $selected = null;
        $unavailable = $hasMore = false;
        $throughId = $nextCursor = $previousCursor = $total = 0;

        try {
            $query = ActivityQuery::filtered($filters, ActivityService::cutoff($settings));
            $page = ActivityFeed::page($query, ActivityService::cutoff($settings), $before, 'submissions' === $view, $after);
            $rows = $page['rows'];
            $hasMore = $page['hasMore'];
            $nextCursor = $page['nextCursor'];
            $previousCursor = $page['previousCursor'];
            $total = $page['total'];
            $throughId = (int) DB::table('freeform_activity')->max('id');
            $this->loadContextNames($rows);
            foreach ($rows as &$row) {
                $row = $this->present($row);
                if ((int) $row['id'] === $selectedId) {
                    $selected = $row;
                }
            }
            unset($row);
            if (!$selected && $selectedId && 'submissions' === $view) {
                $candidate = DB::table('freeform_activity')->where('id', $selectedId)
                    ->where('dateCreated', '>=', ActivityService::cutoff($settings))->first()
                ;
                if ($candidate) {
                    $candidate = (array) $candidate;
                    $chainKey = ActivityFeed::chainKey($candidate);
                    foreach ($rows as $row) {
                        if ($row['chainKey'] === $chainKey) {
                            $this->loadContextNames([$candidate]);
                            $selected = $this->present($candidate + ['chainKey' => $chainKey]);

                            break;
                        }
                    }
                }
            }
            $selected ??= $rows[0] ?? null;
            if ($selected && $selected['submissionId']) {
                $timeline = DB::table('freeform_activity')
                    ->where('submissionId', $selected['submissionId'])->where('formId', $selected['formId'])
                    ->where('dateCreated', '>=', ActivityService::cutoff($settings))
                    ->orderByDesc('id')->limit(30)->get()
                    ->map(static fn ($row) => (array) $row)->all()
                ;
                $this->loadContextNames($timeline);
                $timeline = array_map([$this, 'present'], array_reverse($timeline));
            }
        } catch (\Throwable) {
            $rows = $timeline = [];
            $selected = null;
            $unavailable = true;
        }

        $canReadSubmission = false;
        $canManageForm = false;
        if ($selected && $selected['formId'] && PermissionHelper::checkPermission(Freeform::PERMISSION_SUBMISSIONS_ACCESS)) {
            foreach ([Freeform::PERMISSION_SUBMISSIONS_READ, Freeform::PERMISSION_SUBMISSIONS_MANAGE] as $permission) {
                $canReadSubmission = $canReadSubmission || PermissionHelper::checkPermission($permission)
                    || PermissionHelper::checkPermission(PermissionHelper::prepareNestedPermission($permission, $selected['formId']));
            }
        }
        if ($selected && $selected['formId'] && PermissionHelper::checkPermission(Freeform::PERMISSION_FORMS_ACCESS)) {
            $canManageForm = PermissionHelper::checkPermission(Freeform::PERMISSION_FORMS_MANAGE)
                || PermissionHelper::checkPermission(PermissionHelper::prepareNestedPermission(Freeform::PERMISSION_FORMS_MANAGE, $selected['formId']));
        }

        $submissionUrl = null;
        if ($canReadSubmission && $selected['submissionId']) {
            $isSpam = DB::table(Submission::TABLE_STD)
                ->where('id', $selected['submissionId'])
                ->where('formId', $selected['formId'])
                ->value('isSpam')
            ;
            if (null !== $isSpam) {
                $submissionUrl = Url::cpUrl('freeform/'.($isSpam ? 'spam' : 'submissions').'/'.$selected['submissionId']);
            }
        }

        $formColors = [];
        if ($resultsOnly) {
            $formIds = array_values(array_unique(array_filter(array_column($rows, 'formId'))));
            $formNames = $formIds
                ? DB::table(FormRecord::TABLE_STD)->whereIn('id', $formIds)->pluck('name', 'id')->all()
                : [];
            $status = $unavailable ? 503 : 200;
        } else {
            $status = 200;

            try {
                $colorSql = 'pgsql' === DB::connection()->getDriverName()
                    ? "SUBSTRING(CAST(metadata AS JSONB)->'general'->>'color', 1, 16)"
                    : "SUBSTRING(JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.general.color')), 1, 16)";
                $formRows = DB::table(FormRecord::TABLE_STD)
                    ->select(['id', 'name', DB::raw($colorSql.' as color')])
                    ->get()
                ;
                $formNames = [];
                foreach ($formRows as $formRow) {
                    $id = (int) $formRow->id;
                    $formNames[$id] = $formRow->name;
                    $formColors[$id] = \is_string($formRow->color) && preg_match('/^#[a-f0-9]{3}(?:[a-f0-9]{3})?$/i', $formRow->color) ? $formRow->color : '#64748b';
                }
                natcasesort($formNames);
            } catch (\Throwable) {
                $formNames = $this->forms->getAllFormNames(orderByName: true);
            }
        }

        $pageNumber = min($pageNumber, max(1, (int) ceil($total / ActivityFeed::PAGE_SIZE)));
        $first = $rows ? ($pageNumber - 1) * ActivityFeed::PAGE_SIZE + 1 : 0;
        $pageInfo = [
            'total' => $total, 'first' => $first, 'last' => $rows ? min($total, $first + \count($rows) - 1) : 0,
            'prevUrl' => $rows && $pageNumber > 1 ? Url::cpUrl('freeform/activity', array_merge($filters, ['after' => $previousCursor, 'page' => $pageNumber - 1])) : null,
            'nextUrl' => $rows && $pageNumber * ActivityFeed::PAGE_SIZE < $total ? Url::cpUrl('freeform/activity', array_merge($filters, ['before' => $nextCursor, 'page' => $pageNumber + 1])) : null,
        ];

        $alertCounts = ['error' => 0, 'warning' => 0];
        if (!$resultsOnly && !$unavailable) {
            $activity = Freeform::getInstance()->activity;
            $alertCounts = ['error' => $activity->getErrorCount(), 'warning' => $activity->getOperationalWarningCount()];
        }

        $variables = [
            'alertCounts' => $alertCounts,
            'alertRetentionDays' => max(1, min(365, $settings->activityRetentionDays)),
            'names' => ActivityPolicy::CATEGORY_LABELS,
            'levels' => ActivityPolicy::LEVEL_LABELS,
            'activityView' => $view,
            'total' => $total,
            'pageInfo' => $pageInfo,
            'pageNumber' => $pageNumber,
            'after' => $after,
            'rows' => $rows,
            'selected' => $selected,
            'timeline' => $timeline,
            'hasMore' => $hasMore,
            'nextCursor' => $nextCursor,
            'before' => $before,
            'throughId' => $throughId,
            'exportLimit' => ActivityExport::LIMIT,
            'filters' => $filters,
            'unavailable' => $unavailable,
            'activityEnabled' => $settings->isActivityLoggingEnabled(),
            'settings' => $settings,
            'forms' => $formNames,
            'formColors' => $formColors,
            'canConfigure' => $this->settings->isAllowAdminEdit() && PermissionHelper::checkPermission(Freeform::PERMISSION_SETTINGS_ACCESS),
            'canManage' => PermissionHelper::checkPermission(Freeform::PERMISSION_ACTIVITY_MANAGE),
            'submissionUrl' => $submissionUrl,
            'canManageForm' => $canManageForm,
            'canAccessIntegrations' => PermissionHelper::checkPermission(Freeform::PERMISSION_INTEGRATIONS_ACCESS),
        ];

        if (!$resultsOnly) {
            return $this->renderCpScreen('freeform/activity/index', $variables);
        }

        return $this->renderCpTemplate('freeform/activity/_results', $variables)->setStatusCode($status);
    }

    public function settings(): CpScreenResponse|Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_SETTINGS_ACCESS);
        SoftAssetRegistrar::register(Craft6CpLegacyAsset::class, ActivityLegacyAsset::class);

        return $this->renderSettings($this->settings->getSettingsModel());
    }

    public function saveSettings(Request $request): CpScreenResponse|RedirectResponse|Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_SETTINGS_ACCESS);
        if (!$this->settings->isAllowAdminEdit()) {
            throw new AccessDeniedHttpException('Settings cannot be changed in this environment.');
        }

        $body = $this->body($request)['settings'] ?? $request->input('settings', []);
        if (!\is_array($body)) {
            throw new BadRequestHttpException('Invalid activity mode.');
        }

        try {
            $savedSettings = $this->settings->getSettingsModel();
            $recordingSettings = ActivityInput::recordingSettings($body, $savedSettings->loggingStyle, $savedSettings->activityMode);
        } catch (\InvalidArgumentException $exception) {
            throw new BadRequestHttpException($exception->getMessage());
        }

        $data = $recordingSettings + [
            'activityEnabled' => '1',
            'activityRetentionDays' => filter_var($body['activityRetentionDays'] ?? null, \FILTER_VALIDATE_INT) ?: 0,
            'activityMaxRows' => filter_var($body['activityMaxRows'] ?? null, \FILTER_VALIDATE_INT) ?: 0,
        ];
        $settings = clone $this->settings->getSettingsModel();
        $settings->setAttributes($data, false);
        SoftAssetRegistrar::register(Craft6CpLegacyAsset::class, ActivityLegacyAsset::class);
        if (!$settings->validate()) {
            Flash::error(Freeform::t('Activity settings could not be saved.'));

            return $this->renderSettings($settings);
        }
        if (!$this->settings->saveSettings($data)) {
            Flash::error(Freeform::t('Activity settings could not be saved.'));

            return $this->renderSettings($settings);
        }
        Flash::notice(Freeform::t('Activity settings saved. Recording changes apply to future events. Storage limits apply to existing history during background cleanup.'));

        return $this->redirectToCp('freeform/settings/activity');
    }

    public function export(Request $request): StreamedResponse
    {
        $this->requireActivityAccess();

        try {
            $filters = ActivityInput::filters($request->query());
            $format = $request->query('exportFormat', 'csv');
            if (!\is_string($format) || !\in_array($format, ['csv', 'json'], true)) {
                throw new \InvalidArgumentException('Invalid activity export format.');
            }
        } catch (\InvalidArgumentException $exception) {
            throw new BadRequestHttpException($exception->getMessage());
        }

        $stream = fopen('php://temp/maxmemory:1048576', 'w+');
        if (false === $stream) {
            throw new \RuntimeException('Activity export could not be created.');
        }

        try {
            $query = ActivityQuery::filtered($filters, ActivityService::cutoff($this->settings->getSettingsModel()));
            ActivityExport::write($stream, ActivityExport::rows($query), $format);
            rewind($stream);
        } catch (\Throwable $exception) {
            fclose($stream);

            throw $exception;
        }

        $filename = 'freeform-activity-'.gmdate('Ymd-His').'.'.$format;
        $mime = 'json' === $format ? 'application/json' : 'text/csv; charset=UTF-8';

        return response()->streamDownload(static function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        }, $filename, [
            'Content-Type' => $mime,
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function clear(Request $request): RedirectResponse
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_ACTIVITY_MANAGE);

        try {
            $throughId = ActivityInput::id($this->body($request)['throughId'] ?? $request->input('throughId', 0));
        } catch (\InvalidArgumentException $exception) {
            throw new BadRequestHttpException($exception->getMessage());
        }
        $throughId = min($throughId, (int) DB::table('freeform_activity')->max('id'));
        app(FreeformQueueHandler::class)->push(new PurgeActivityJob(['throughId' => $throughId]));
        Flash::notice(Freeform::t('Activity cleanup is queued. Existing history will be cleared in the background. New events and technical log files will be kept.'));

        return $this->redirectToCp('freeform/activity');
    }

    public function resolve(Request $request): RedirectResponse
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_ACTIVITY_MANAGE);

        $post = $this->body($request);
        if ([] === $post) {
            $post = $request->all();
        }

        try {
            $scope = $post['scope'] ?? 'event';
            if (!\in_array($scope, ['event', 'submission'], true)) {
                throw new \InvalidArgumentException('Invalid activity resolution scope.');
            }
            $resolved = '1' === ActivityInput::enabled($post['resolved'] ?? '1');
            Freeform::getInstance()->activity->setResolved(
                ActivityInput::id($post['eventId'] ?? null),
                ActivityInput::id($post['throughId'] ?? null),
                $resolved,
                'submission' === $scope,
            );
        } catch (\InvalidArgumentException $exception) {
            throw new BadRequestHttpException($exception->getMessage());
        }
        Flash::notice(Freeform::t($resolved ? 'Activity marked as resolved. History has been kept.' : 'Activity reopened. Unresolved issues appear in alerts again.'));

        return $this->redirectAfterSave($post['redirect'] ?? null, 'freeform/activity');
    }

    public function present(array $row): array
    {
        return ActivityPresentation::present($row, [], $this->integrationNames, $this->notificationNames);
    }

    private function requireActivityAccess(): void
    {
        if (PermissionHelper::checkPermission(Freeform::PERMISSION_SETTINGS_ACCESS)) {
            return;
        }
        $this->requireFreeformPermission(Freeform::PERMISSION_ACTIVITY_ACCESS);
    }

    /** @param list<array<string, mixed>> $rows */
    private function loadContextNames(array $rows): void
    {
        $integrations = $notifications = [];
        foreach ($rows as $row) {
            $metadata = \is_array($row['metadata'] ?? null) ? $row['metadata'] : json_decode($row['metadata'] ?? '{}', true);
            $metadata = ActivityPolicy::metadata(\is_array($metadata) ? $metadata : []);
            if (isset($metadata['integrationId']) && !isset($this->resolvedIntegrations[$metadata['integrationId']])) {
                $integrations[] = $metadata['integrationId'];
            }
            if (isset($metadata['notificationId']) && !isset($this->resolvedNotifications[$metadata['notificationId']])) {
                $notifications[] = $metadata['notificationId'];
            }
        }
        foreach ($integrations as $id) {
            $this->resolvedIntegrations[$id] = true;
        }
        foreach ($notifications as $id) {
            $this->resolvedNotifications[$id] = true;
        }

        try {
            if ($integrations) {
                $this->integrationNames += DB::table('freeform_integrations')
                    ->whereIn('id', array_unique($integrations))
                    ->selectRaw('id, SUBSTRING(name, 1, 160) as name')
                    ->pluck('name', 'id')
                    ->all()
                ;
            }
        } catch (\Throwable) {
        }

        try {
            if ($notifications) {
                $name = 'pgsql' === DB::connection()->getDriverName()
                    ? "SUBSTRING(CAST(metadata AS JSONB)->>'name', 1, 160)"
                    : "SUBSTRING(JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.name')), 1, 160)";
                $names = DB::table('freeform_forms_notifications')
                    ->whereIn('id', array_unique($notifications))
                    ->selectRaw("id, {$name} as name")
                    ->get()
                ;
                foreach ($names as $record) {
                    if (\is_string($record->name) && '' !== trim($record->name)) {
                        $this->notificationNames[(int) $record->id] = $record->name;
                    }
                }
            }
        } catch (\Throwable) {
        }
    }

    private function renderSettings(object $settings): CpScreenResponse|Response
    {
        SoftAssetRegistrar::register(SettingsCardsLegacyAsset::class);

        return $this->renderCpScreen('freeform/settings/activity', [
            'settings' => $settings,
            'loggingStyle' => $settings->getEffectiveLoggingStyle(),
            'readOnly' => !$this->settings->isAllowAdminEdit(),
            'catalog' => ActivityPolicy::EVENTS,
            'examples' => ActivityExamples::all(),
            'options' => ActivityPolicy::options($settings->activityMode, $settings->activityEvents),
            'customOptions' => $settings->activityEvents ? ActivityPolicy::options('custom', $settings->activityEvents) : null,
            'presets' => array_combine(ActivityPolicy::MODES, array_map(static fn ($mode) => ActivityPolicy::options($mode), ActivityPolicy::MODES)),
        ]);
    }
}
