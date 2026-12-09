<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use Illuminate\Http\Response;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Services\ActivityService;
use Solspace\Freeform\Services\SettingsService;

/**
 * Native Craft 6 CP endpoint — activity alert counts.
 * Legacy Yii: `GET freeform/api/activity-alerts` (no extra permission beyond CP access).
 */
final class ActivityAlertsController
{
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly ActivityService $activityService,
        private readonly SettingsService $settingsService,
    ) {}

    public function __invoke(): Response
    {
        $settings = $this->settingsService->getSettingsModel();
        $style = $settings->getEffectiveLoggingStyle();

        $errorLog = self::resolveErrorLog(
            $style,
            PermissionHelper::checkPermission(Freeform::PERMISSION_SETTINGS_ACCESS),
            static fn () => PermissionHelper::checkPermission(Freeform::PERMISSION_ACTIVITY_ACCESS),
        );

        $warningCounts = 'activity' === $errorLog
            ? ['activity' => $this->activityService->getOperationalWarningCount()]
            : [];

        return $this->serializedJson(self::toPayload(
            $errorLog,
            'activity' === $errorLog ? $this->activityService->getErrorCount() : 0,
            'activity' === $errorLog ? $settings->activityRetentionDays : 0,
            $warningCounts,
        ));
    }

    /**
     * @param callable(): bool $canAccessActivity evaluated only when the user lacks settings access
     */
    public static function resolveErrorLog(string $style, bool $canAccessSettings, callable $canAccessActivity): ?string
    {
        return match ($style) {
            'activity' => $canAccessSettings || $canAccessActivity() ? 'activity' : null,
            default => null,
        };
    }

    /**
     * @param array<string, int> $warningCounts
     *
     * @return array{errors: int, errorLog: ?string, activityRetentionDays: ?int, warningLogs: list<array{log: string, count: int}>}
     */
    public static function toPayload(?string $errorLog, int $errors, int $retentionDays, array $warningCounts): array
    {
        $warningLogs = [];
        foreach ($warningCounts as $log => $count) {
            if ($count) {
                $warningLogs[] = ['log' => $log, 'count' => $count];
            }
        }

        return [
            'errors' => $errors,
            'errorLog' => $errorLog,
            'activityRetentionDays' => 'activity' === $errorLog ? max(1, min(365, $retentionDays)) : null,
            'warningLogs' => $warningLogs,
        ];
    }
}
