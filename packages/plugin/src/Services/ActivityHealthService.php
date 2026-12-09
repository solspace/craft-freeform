<?php

namespace Solspace\Freeform\Services;

use CraftCms\Cms\Support\Url;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Activity\ActivityPolicy;
use Solspace\Freeform\Library\Activity\ActivityPresentation;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/** Personal dashboard reporting; counts describe recorded events, not delivery or success rates. */
class ActivityHealthService extends BaseService
{
    private const RECENT_LIMIT = 20;

    public static function canAccess(): bool
    {
        return PermissionHelper::checkPermission(Freeform::PERMISSION_SETTINGS_ACCESS) || PermissionHelper::checkPermission(Freeform::PERMISSION_ACTIVITY_ACCESS);
    }

    public function navigation(int $days): array
    {
        $settings = $this->getSettingsService()->getSettingsModel();
        $style = $settings->getEffectiveLoggingStyle();
        if (!self::canAccess()) {
            throw new AccessDeniedHttpException('Log access is required.');
        }
        $days = max(1, min(365, $days));
        if ('activity' === $style) {
            $days = min($days, max(1, min(365, $settings->activityRetentionDays)));
        }
        $links = [];
        if ('activity' === $style) {
            $links[] = ['label' => Freeform::t('Open Activity Log'), 'url' => Url::cpUrl('freeform/activity', ['view' => 'events', 'days' => $days])];
        }

        return ['days' => $days, 'period' => 1 === $days ? Freeform::t('Past 24 hours') : Freeform::t('Past {days} days', ['days' => $days]), 'scope' => Freeform::t('All forms'), 'links' => $links];
    }

    public function snapshot(int $days, array $events, bool $showRecent = true): array
    {
        if (!self::canAccess()) {
            throw new AccessDeniedHttpException('Activity access is required.');
        }
        $settings = $this->getSettingsService()->getSettingsModel();
        $style = $settings->getEffectiveLoggingStyle();
        $days = max(1, min(365, $days));
        $retention = max(1, min(365, $settings->activityRetentionDays));
        $effectiveDays = 'activity' === $style ? min($days, $retention) : $days;
        $until = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $since = $until->modify('-'.$effectiveDays.' days');
        $result = ['available' => true, 'style' => $style, 'mode' => $settings->activityMode, 'days' => $effectiveDays, 'requestedDays' => $days, 'retentionDays' => $retention, 'errors' => 0, 'warnings' => 0, 'breakdown' => [], 'recorded' => 0, 'trend' => [], 'recent' => [], 'errorUrl' => null, 'warningUrl' => null, 'settingsUrl' => null, 'links' => []];
        if ('none' === $style && PermissionHelper::checkPermission(Freeform::PERMISSION_SETTINGS_ACCESS) && $this->getSettingsService()->isAllowAdminEdit()) {
            $result['settingsUrl'] = Url::cpUrl('freeform/settings/activity');
        }

        try {
            if ('activity' === $style) {
                $base = DB::table('freeform_activity')
                    ->where('dateCreated', '>=', $since->format('Y-m-d H:i:s'))
                    ->where('dateCreated', '<=', $until->format('Y-m-d H:i:s'))
                ;
                $issues = (clone $base)->whereNull('resolvedAt')->where(static function (Builder $open): void {
                    $open->where('level', 'error')
                        ->orWhere(static function (Builder $warning): void {
                            $warning->where('level', 'warning')->where('category', 'system');
                        })
                    ;
                });
                $counts = (clone $issues)->selectRaw('level, COUNT(*) as count')->groupBy('level')->pluck('count', 'level');
                $result['errors'] = (int) ($counts['error'] ?? 0);
                $result['warnings'] = (int) ($counts['warning'] ?? 0);
                $totals = (clone $base)->selectRaw('event, COUNT(*) as count')->groupBy('event')->pluck('count', 'event');
                $result['recorded'] = (int) $totals->sum();
                $daily = (clone $base)->selectRaw('DATE(dateCreated) as day, COUNT(*) as count')->groupBy(DB::raw('DATE(dateCreated)'))->pluck('count', 'day');
                $firstDay = $since->setTime(0, 0);
                $dayCount = (int) $firstDay->diff($until->setTime(0, 0))->days + 1;
                $bucketCount = min(28, $dayCount);
                $buckets = array_fill(0, $bucketCount, 0);
                for ($i = 0; $i < $dayCount; ++$i) {
                    $buckets[min($bucketCount - 1, (int) floor($i * $bucketCount / $dayCount))] += (int) ($daily[$firstDay->modify('+'.$i.' days')->format('Y-m-d')] ?? 0);
                }
                $peak = max(1, max($buckets));
                foreach ($buckets as $count) {
                    $result['trend'][] = ['count' => $count, 'height' => round(100 * $count / $peak, 2)];
                }
                $recording = ActivityPolicy::options($settings->activityMode, $settings->activityEvents);
                foreach (array_intersect(array_keys(ActivityPolicy::EVENTS), $events) as $event) {
                    $result['breakdown'][] = ['event' => $event, 'label' => ActivityPolicy::EVENTS[$event][0], 'count' => (int) ($totals[$event] ?? 0), 'recording' => $recording[$event]];
                }
                $result['errorUrl'] = Url::cpUrl('freeform/activity', ['view' => 'events', 'resolution' => 'open', 'level' => 'error', 'days' => $effectiveDays]);
                $result['warningUrl'] = Url::cpUrl('freeform/activity', ['view' => 'events', 'resolution' => 'open', 'level' => 'warning', 'category' => 'system', 'days' => $effectiveDays]);
                $result['links'][] = ['label' => 'Open Activity Log', 'url' => Url::cpUrl('freeform/activity', ['view' => 'events', 'days' => $effectiveDays])];
                if ($showRecent) {
                    foreach ((clone $issues)->orderByDesc('dateCreated')->orderByDesc('id')->limit(self::RECENT_LIMIT)->get() as $row) {
                        $row = ActivityPresentation::present((array) $row);
                        $result['recent'][] = ['title' => $row['title'], 'level' => $row['level'], 'date' => $row['dateCreated'], 'url' => Url::cpUrl('freeform/activity', ['view' => 'events', 'eventId' => $row['id']])];
                    }
                }
            }
        } catch (\Throwable) {
            $result['available'] = false;
            $result['breakdown'] = $result['recent'] = [];
        }

        return $result;
    }
}
