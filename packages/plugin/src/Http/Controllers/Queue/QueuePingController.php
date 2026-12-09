<?php

namespace Solspace\Freeform\Http\Controllers\Queue;

use CraftCms\Cms\Cms;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Integrations\Single\FormMonitor\FormMonitor;
use Solspace\Freeform\Records\IntegrationRecord;
use Solspace\Freeform\Services\Integrations\IntegrationsService;
use Solspace\Freeform\Services\SettingsService;

/**
 * Native Craft 6 front-end queue ping.
 *
 * `GET|POST freeform/api/native/queue/ping` mirrors Yii `QueueController::actionPing()`
 * (`freeform/queue/ping`): same auth (Form Monitor headers when the managed pinger is enabled,
 * then the `X-Freeform-Queue-Token` header / `token` param), same rate limiting and payloads.
 * Anonymous; no CSRF (token-authenticated).
 *
 * Queue run uses Laravel `queue:work --once` (same as Craft 6 CP queue runner). Rate-limit lock
 * is `Freeform::isLocked()`; last-ping timestamp uses Laravel Cache. Form Monitor lookup still
 * uses `IntegrationRecord` (ActiveRecord).
 */
final class QueuePingController
{
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly SettingsService $settings,
        private readonly IntegrationsService $integrations,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $settings = $this->settings->getSettingsModel();

        // Verify Form Monitor authentication when managed pinger is enabled
        if ($settings->managedPingerEnabled && !$this->isValidFormMonitorRequest($request)) {
            return $this->jsonPayload(['ok' => false, 'error' => 'invalid_fm_request'], 401);
        }

        $token = $request->headers->get('X-Freeform-Queue-Token') ?? $request->input('token');
        if (!self::isValidPingToken($token, $settings->queuePingToken)) {
            return $this->jsonPayload(['ok' => false, 'error' => 'unauthorized'], 401);
        }

        $ttl = self::resolveInterval((int) $settings->queuePingMinIntervalSeconds);
        if (Freeform::isLocked('freeform-queue-ping-lock', $ttl)) {
            return $this->jsonPayload(['ok' => true, 'skipped' => 'rate-limited', 'minInterval' => $ttl]);
        }

        $started = microtime(true);
        $processed = false;
        $error = null;

        try {
            Artisan::call('queue:work', [
                '--queue' => collect([Cms::config()->queue->name, Cms::config()->queue->lowPriorityName])
                    ->unique()
                    ->join(','),
                '--memory' => Cms::config()->phpMaxMemoryLimit ?: '1536M',
                '--once' => true,
            ]);
            $processed = true;
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }

        Cache::put('freeform.queue.lastPingAt', time(), 86400);

        return $this->jsonPayload([
            'ok' => $processed && !$error,
            'processed' => $processed,
            'durationMs' => (int) round((microtime(true) - $started) * 1000),
            'error' => $error,
        ]);
    }

    /**
     * Constant-time comparison; an unset/empty configured token never authenticates.
     */
    public static function isValidPingToken(mixed $given, ?string $expected): bool
    {
        return \is_string($given)
            && '' !== $given
            && \is_string($expected)
            && '' !== $expected
            && hash_equals($expected, $given);
    }

    /**
     * Minimum seconds between queue runs (never below 5).
     */
    public static function resolveInterval(int $configured): int
    {
        return max(5, $configured);
    }

    private function isValidFormMonitorRequest(Request $request): bool
    {
        if ('pinger' !== $request->headers->get('X-Form-Monitor-Service')) {
            return false;
        }

        $fmToken = $request->headers->get('X-Form-Monitor-Token');
        if (!$fmToken) {
            return false;
        }

        $requestToken = $this->getFormMonitorIntegration()?->getRequestToken();
        if (!$requestToken) {
            return false;
        }

        return hash_equals($requestToken, $fmToken);
    }

    private function getFormMonitorIntegration(): ?FormMonitor
    {
        try {
            $record = IntegrationRecord::find()
                ->where(['class' => FormMonitor::class])
                ->one()
            ;

            if (!$record) {
                return null;
            }

            $model = $this->integrations->getById((int) $record->id);
            if (!$model) {
                return null;
            }

            $integration = $model->getIntegrationObject();

            return $integration instanceof FormMonitor ? $integration : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
