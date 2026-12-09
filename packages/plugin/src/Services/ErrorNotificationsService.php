<?php

namespace Solspace\Freeform\Services;

use CraftCms\Cms\Support\Env;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Support\Url;
use CraftCms\Cms\View\TemplateMode;
use Illuminate\Support\Facades\Cache;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Activity\ActivityPolicy;
use Solspace\Freeform\Library\Activity\ActivityPresentation;
use Solspace\Freeform\Library\DataObjects\NotificationTemplate;
use Solspace\Freeform\Library\Logging\FreeformLogRecord;

use function CraftCms\Cms\craftAuth;

class ErrorNotificationsService extends BaseService
{
    private const CACHE_KEY_PREFIX = 'freeform:error-notification';
    private const CACHE_TTL_SECONDS = 3600; // 1-hour cooldown to avoid duplicate alerts
    private const TEMPLATE_PATH = __DIR__.'/../templates/_templates/email/error-report.twig';
    private const MAX_DEPTH = 6;
    private bool $sending = false;

    public function handleActivity(string $event, ?int $formId, ?int $submissionId, array $metadata): void
    {
        if ('error' !== (ActivityPolicy::EVENTS[$event][3] ?? null)) {
            return;
        }
        if ('email-error' === $event) {
            unset($metadata['diagnostics']);
        }
        $row = ActivityPresentation::present(['event' => $event, 'formId' => $formId, 'submissionId' => $submissionId, 'metadata' => $metadata, 'dateCreated' => new \DateTimeImmutable('now', new \DateTimeZone('UTC'))]);
        $this->handle(new FreeformLogRecord(
            message: $row['title'],
            channel: 'Activity: '.$row['category'],
            datetime: $row['dateCreated'],
            context: ['activityEvent' => $event, 'formId' => $formId, 'submissionId' => $submissionId] + $row['metadata'],
            extra: [],
            levelValue: 400,
            levelName: 'ERROR',
        ));
    }

    public function handle(FreeformLogRecord $record): void
    {
        if ($this->sending) {
            return;
        }
        $recipients = $this->getSettingsService()->getErrorNotificationRecipients();
        if (!\count($recipients)) {
            return;
        }

        $exception = $this->extractException($record);
        $context = $this->normalizeContext($record->context, $exception);
        $extra = $this->normalizeContext($record->extra ?? []);

        $fingerprint = $this->buildFingerprint($record, $exception, $context);
        $cacheKey = \sprintf('%s:%s', self::CACHE_KEY_PREFIX, $fingerprint);

        if (Cache::has($cacheKey)) {
            return;
        }

        Cache::put($cacheKey, true, self::CACHE_TTL_SECONDS);

        try {
            $notification = NotificationTemplate::fromFile(self::TEMPLATE_PATH, false);
        } catch (\Throwable) {
            return;
        }

        $mailerService = Freeform::getInstance()->mailer;

        $this->sending = true;

        try {
            TemplateMode::with(TemplateMode::Cp, function () use ($mailerService, $notification, $record, $context, $extra, $fingerprint, $exception, $recipients): void {
                $variables = [
                    'log' => [
                        'message' => $record->message,
                        'shortMessage' => $this->shorten($record->message),
                        'level' => $record->getLevelName(),
                        'channel' => $record->channel,
                        'datetime' => $record->datetime,
                        'context' => $context,
                        'contextDump' => $this->contextToString($context),
                        'extra' => $extra,
                        'fingerprint' => $fingerprint,
                    ],
                    'exception' => $this->exceptionToArray($exception),
                    'request' => 'email-error' === ($context['activityEvent'] ?? null) ? null : $this->getRequestContext(),
                    'site' => $this->getSiteContext(),
                    'cooldownSeconds' => self::CACHE_TTL_SECONDS,
                    'logReview' => $this->getLogReview(),
                ];

                $message = $mailerService->compileMessage($notification, $variables);
                $recipientList = $mailerService->processRecipients($recipients);

                if (!\count($recipientList)) {
                    return;
                }

                $message->setTo($recipientList);
                $message->send();
            });
        } catch (\Throwable $exception) {
            // Swallow mailer issues to avoid recursive logging loops.
        } finally {
            $this->sending = false;
        }
    }

    protected function getLogReview(): ?array
    {
        return match ($this->getSettingsService()->getSettingsModel()->getEffectiveLoggingStyle()) {
            'activity' => ['url' => Url::cpUrl('freeform/activity', ['view' => 'events', 'resolution' => 'open', 'level' => 'error']), 'label' => Freeform::t('View Activity Log')],
            default => null,
        };
    }

    private function extractException(FreeformLogRecord $record): ?\Throwable
    {
        $context = $record->context;
        $exception = $context['exception'] ?? null;

        if ($exception instanceof \Throwable) {
            return $exception;
        }

        return null;
    }

    private function normalizeContext(array $context, ?\Throwable $exception = null, int $depth = 0): array
    {
        if ($depth > self::MAX_DEPTH) {
            return ['__truncated' => true];
        }

        unset($context['exception']);

        return array_map(
            fn ($value) => $this->normalizeValue($value, $depth + 1),
            $context,
        );
    }

    private function normalizeValue(mixed $value, int $depth = 0): mixed
    {
        if ($depth > self::MAX_DEPTH) {
            return '[depth truncated]';
        }

        if ($value instanceof \Throwable) {
            return $this->exceptionToArray($value);
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format(\DateTimeInterface::ATOM);
        }

        if (\is_array($value)) {
            $normalized = [];
            foreach ($value as $key => $item) {
                $normalized[$key] = $this->normalizeValue($item, $depth + 1);
            }

            return $normalized;
        }

        if ($value instanceof \Stringable) {
            return (string) $value;
        }

        if (\is_object($value)) {
            return method_exists($value, '__toString') ? (string) $value : $value::class;
        }

        if (\is_resource($value)) {
            return \sprintf('resource(%s)', get_resource_type($value) ?: 'unknown');
        }

        return $value;
    }

    private function exceptionToArray(?\Throwable $exception): ?array
    {
        if (!$exception) {
            return null;
        }

        return [
            'class' => $exception::class,
            'message' => $exception->getMessage(),
            'code' => $exception->getCode(),
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
            'trace' => explode("\n", $exception->getTraceAsString()),
        ];
    }

    private function getRequestContext(): ?array
    {
        if (app()->runningInConsole()) {
            return [
                'type' => 'console',
                'command' => implode(' ', $_SERVER['argv'] ?? []),
            ];
        }

        $request = request();
        $user = craftAuth()->user();
        $contextUser = null;
        if ($user) {
            $identifier = $user->email ?? $user->username ?? 'User';
            $contextUser = \sprintf('%s (ID: %d)', $identifier, $user->id);
        }

        return [
            'type' => $request->isCpRequest() ? 'cp' : 'site',
            'method' => $request->method(),
            'url' => $request->fullUrl(),
            'referrer' => $request->headers->get('referer'),
            'ip' => $request->ip(),
            'user' => $contextUser,
            'userAgent' => $request->userAgent(),
        ];
    }

    private function getSiteContext(): array
    {
        $site = Sites::getCurrentSite();

        return [
            'name' => $site?->name,
            'handle' => $site?->handle,
            'baseUrl' => $site?->baseUrl,
            'environment' => Env::get('CRAFT_ENVIRONMENT') ?? Env::get('ENVIRONMENT') ?? 'production',
        ];
    }

    private function buildFingerprint(FreeformLogRecord $record, ?\Throwable $exception = null, array $context = []): string
    {
        if (isset($context['activityEvent'])) {
            $context = array_intersect_key($context, array_flip(['activityEvent', 'formId', 'submissionId', 'reasonCode', 'integrationId', 'notificationId', 'emailType']));
        }
        $payload = [
            'channel' => $record->channel,
            'level' => $record->getLevelValue(),
            'message' => $record->message,
        ];

        if ($exception) {
            $payload['exception'] = [
                'class' => $exception::class,
                'code' => $exception->getCode(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ];
        } elseif (!empty($context)) {
            $payload['context'] = $this->filterContextForFingerprint($context);
        }

        try {
            $encoded = json_encode($payload, \JSON_UNESCAPED_SLASHES);
        } catch (\Throwable) {
            $encoded = serialize($payload);
        }

        return sha1($encoded);
    }

    private function filterContextForFingerprint(array $context, int $depth = 0): array
    {
        if ($depth > 4) {
            return ['__truncated' => true];
        }

        $filtered = [];

        foreach ($context as $key => $value) {
            if (\in_array($key, ['datetime', 'timestamp', 'time', 'requestId'], true)) {
                continue;
            }

            if (\is_array($value)) {
                $filtered[$key] = $this->filterContextForFingerprint($value, $depth + 1);

                continue;
            }

            $filtered[$key] = $this->normalizeValue($value);
        }

        return $filtered;
    }

    private function shorten(string $message, int $limit = 120): string
    {
        $message = trim($message);

        $length = \function_exists('mb_strlen') ? mb_strlen($message) : \strlen($message);
        if ($length <= $limit) {
            return $message;
        }

        $slice = \function_exists('mb_substr') ? mb_substr($message, 0, $limit - 3) : substr($message, 0, $limit - 3);

        return rtrim($slice).'...';
    }

    private function contextToString(array $context): string
    {
        if (empty($context)) {
            return '';
        }

        try {
            return json_encode($context, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES);
        } catch (\Throwable) {
            return print_r($context, true);
        }
    }
}
