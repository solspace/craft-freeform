<?php

namespace Solspace\Freeform\Http\Controllers\Cp;

use CraftCms\Cms\Http\Responses\CpScreenResponse;
use CraftCms\Cms\Support\Facades\Template;
use CraftCms\Cms\View\TemplateMode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\AuthorizesFreeformRequests;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Http\Controllers\Cp\Concerns\RendersCpTemplates;
use Solspace\Freeform\Library\Database\IntegrityScan;
use Solspace\Freeform\Library\Database\OrphanedSubmissionScanner;
use Solspace\Freeform\Library\Diagnostics\DiagnosticsPageContext;
use Solspace\Freeform\Library\Diagnostics\IntegrationReadinessScan;
use Solspace\Freeform\Library\Diagnostics\NotificationReadinessScan;
use Solspace\Freeform\Library\Diagnostics\QueueHealthScan;
use Solspace\Freeform\Library\Diagnostics\ReadinessLinks;
use Solspace\Freeform\Library\Diagnostics\UploadIntegrityScan;
use Solspace\Freeform\Library\Helpers\SitesHelper;
use Solspace\Freeform\Library\Resources\Craft6CpLegacyAsset;
use Solspace\Freeform\Library\Resources\DiagnosticsLegacyAsset;
use Solspace\Freeform\Library\Resources\SoftAssetRegistrar;
use Solspace\Freeform\Services\DiagnosticsService;
use Solspace\Freeform\Services\PreflightService;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

use function CraftCms\Cms\craftAuth;

/**
 * Native Craft 6 CP: Diagnostics pages + scan AJAX.
 *
 * Port of Yii `DiagnosticsController`. assets via {@see SoftAssetRegistrar}.
 */
final class DiagnosticsPageController
{
    use AuthorizesFreeformRequests;
    use ReadsRequestBody;
    use RendersCpTemplates;
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly DiagnosticsService $diagnostics,
        private readonly PreflightService $preflight,
    ) {}

    public function index(): CpScreenResponse|Response
    {
        $this->requireSettingsAccess();
        SoftAssetRegistrar::register(Craft6CpLegacyAsset::class, DiagnosticsLegacyAsset::class);

        return $this->renderCpScreen(
            'freeform/settings/_diagnostics',
            DiagnosticsPageContext::index($this->diagnostics),
        );
    }

    public function craftPreflight(): CpScreenResponse|Response
    {
        $this->requireSettingsAccess();
        SoftAssetRegistrar::register(Craft6CpLegacyAsset::class, DiagnosticsLegacyAsset::class);

        return $this->renderCpScreen(
            'freeform/settings/_craft-preflight',
            DiagnosticsPageContext::preflight($this->preflight),
        );
    }

    public function checkDatabaseIntegrity(): JsonResponse
    {
        $this->requireSettingsAccess();

        try {
            $database = $this->diagnostics->getDatabaseChecks();
            [$warnings, $suggestions] = self::compileBanners($database);

            return $this->jsonPayload([
                'needsAttention' => (bool) ($warnings || $suggestions),
                'html' => Template::renderTemplate('freeform/settings/_database-check', ['database' => $database], TemplateMode::Cp),
                'report' => implode("\n", self::compileReportItems($database)),
            ]);
        } catch (\Throwable $exception) {
            Log::warning('Unable to check Freeform database integrity: '.$exception->getMessage(), ['category' => 'freeform']);

            return $this->scanFailure();
        }
    }

    public function scanOrphanedSubmissions(Request $request): JsonResponse
    {
        $this->requireSettingsAccess();

        $post = $this->body($request);
        $cursor = filter_var($post['cursor'] ?? 0, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $maxId = $post['maxId'] ?? null;
        if (null !== $maxId) {
            $maxId = filter_var($maxId, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        }

        if (false === $cursor || false === $maxId) {
            throw new BadRequestHttpException('Invalid scan cursor.');
        }

        try {
            return $this->jsonPayload((new OrphanedSubmissionScanner())->scan($cursor, $maxId));
        } catch (\Throwable $exception) {
            Log::warning('Unable to scan orphaned Freeform submissions: '.$exception->getMessage(), ['category' => 'freeform']);

            return $this->scanFailure();
        }
    }

    public function scanRelatedData(Request $request): JsonResponse
    {
        $this->requireSettingsAccess();

        $post = $this->body($request);
        $scanId = $post['scanId'] ?? null;
        if (null !== $scanId && (!\is_string($scanId) || !preg_match('/^[a-f0-9]{32}$/D', $scanId))) {
            throw new BadRequestHttpException('Invalid scan ID.');
        }
        $owner = (string) craftAuth()->id();
        $cacheKey = 'freeform-integrity-scan:'.$owner.':';
        $scan = new IntegrityScan();

        try {
            if (null === $scanId) {
                $scanId = bin2hex(random_bytes(16));
                $state = ['tasks' => $scan->getTasks(), 'task' => 0, 'cursor' => 0, 'maxId' => null, 'affected' => 0, 'scanned' => 0, 'results' => []];
            } else {
                $state = Cache::get($cacheKey.$scanId);
                if (null === $state) {
                    return $this->scanFailure(Freeform::t('The scan expired. Start a new scan.'));
                }
            }

            $task = $state['tasks'][$state['task']] ?? null;
            if ($task) {
                $result = $scan->scanTask($task, $state['cursor'], $state['maxId']);
                $state['cursor'] = $result['cursor'];
                $state['maxId'] = $result['maxId'];
                $state['scanned'] += $result['scanned'];
                $state['affected'] += $result['affected'];
                if ($result['complete']) {
                    $rawTable = preg_replace(['/^\{\{%/', '/\}\}$/'], '', (string) $task['table']);
                    $state['results'][] = [
                        'table' => $rawTable,
                        'columns' => $task['columns'] ?? [],
                        'type' => $task['type'],
                        'count' => $state['affected'],
                        'error' => $result['error'],
                    ];
                    ++$state['task'];
                    $state['cursor'] = $state['affected'] = 0;
                    $state['maxId'] = null;
                }
            }
            $complete = $state['task'] >= \count($state['tasks']);
            if (!Cache::put($cacheKey.$scanId, $state, 3600)) {
                return $this->scanFailure(Freeform::t('The scan progress could not be saved. Check the Craft cache configuration.'));
            }

            return $this->jsonPayload([
                'scanId' => $scanId,
                'complete' => $complete,
                'completedChecks' => $state['task'],
                'totalChecks' => \count($state['tasks']),
                'scanned' => $state['scanned'],
                'results' => array_values(array_map(
                    static fn ($result) => array_replace($result, ['error' => $result['error'] ? Freeform::t($result['error']) : null]),
                    array_filter($state['results'], static fn ($result) => $result['count'] || $result['error'])
                )),
            ]);
        } catch (\Throwable $exception) {
            Log::warning('Unable to scan Freeform related data: '.$exception->getMessage(), ['category' => 'freeform']);

            return $this->scanFailure();
        }
    }

    public function scanUploadedFiles(Request $request): JsonResponse
    {
        return $this->scanReadiness($request, 'uploads');
    }

    public function scanNotifications(Request $request): JsonResponse
    {
        return $this->scanReadiness($request, 'notifications');
    }

    public function scanIntegrations(Request $request): JsonResponse
    {
        return $this->scanReadiness($request, 'integrations');
    }

    public function scanQueue(Request $request): JsonResponse
    {
        return $this->scanReadiness($request, 'queue');
    }

    /**
     * @return array{0: list, 1: list, 2: list}
     */
    public static function compileBanners(mixed $items): array
    {
        $warnings = $suggestions = $notices = [];
        foreach ($items as $item) {
            if (\is_array($item)) {
                [$subWarnings, $subSuggestions, $subNotices] = self::compileBanners($item);
                $warnings = array_merge($warnings, $subWarnings);
                $suggestions = array_merge($suggestions, $subSuggestions);
                $notices = array_merge($notices, $subNotices);

                continue;
            }

            if ($item->getWarnings()) {
                $warnings = array_merge($warnings, $item->getWarnings());
            }
            if ($item->getNotices()) {
                $notices = array_merge($notices, $item->getNotices());
            }
            if ($item->getSuggestions()) {
                $suggestions = array_merge($suggestions, $item->getSuggestions());
            }
        }

        return [$warnings, $suggestions, $notices];
    }

    public static function compileReportItems(array $items): array
    {
        $lines = [];
        foreach ($items as $heading => $item) {
            if (\is_array($item)) {
                $lines[] = $heading;
                $lines = array_merge($lines, self::compileReportItems($item));

                continue;
            }

            $markup = (string) $item->getMarkup();
            if ('' === $markup) {
                continue;
            }

            $status = null;
            if ($item->getWarnings()) {
                $status = 'Potential issue';
            } elseif ($item->getSuggestions()) {
                $status = 'Warning';
            } elseif ($item->getNotices()) {
                $status = 'Notice';
            } elseif (preg_match('/\bdiag-(enabled|disabled|warning|info)\b/', $markup, $matches)) {
                $status = match ($matches[1]) {
                    'enabled' => 'Enabled / Valid',
                    'disabled' => 'Disabled',
                    'warning' => 'Potential issue',
                    'info' => 'Notice',
                };
            }

            $text = trim(html_entity_decode(strip_tags($markup), \ENT_QUOTES | \ENT_HTML5, 'UTF-8'));
            $lines[] = $text.($status ? ' ['.Freeform::t($status).']' : '');
            foreach ($item->getAllValidators() as $validator) {
                $lines[] = '  - '.trim(html_entity_decode(strip_tags((string) $validator->getMessage()), \ENT_QUOTES | \ENT_HTML5, 'UTF-8'));
            }
        }

        return $lines;
    }

    private function scanReadiness(Request $request, string $kind): JsonResponse
    {
        $this->requireSettingsAccess();

        $post = $this->body($request);
        $scanId = $post['scanId'] ?? null;
        if (null !== $scanId && (!\is_string($scanId) || !preg_match('/^[a-f0-9]{32}$/D', $scanId))) {
            throw new BadRequestHttpException('Invalid scan ID.');
        }
        $owner = (string) craftAuth()->id();
        $cacheKey = 'freeform-readiness-scan:'.$owner.':'.$kind.':';

        try {
            $scan = match ($kind) {
                'uploads' => new UploadIntegrityScan(sitesEnabled: SitesHelper::isEnabled()),
                'integrations' => new IntegrationReadinessScan(),
                'queue' => new QueueHealthScan(),
                default => new NotificationReadinessScan(),
            };
            if (null === $scanId) {
                $scanId = bin2hex(random_bytes(16));
                $state = ['tasks' => $scan->getTasks(), 'task' => 0, 'cursor' => 0, 'maxId' => null, 'offset' => 0, 'scanned' => 0, 'issues' => 0, 'skipped' => 0, 'info' => 0, 'results' => []];
            } else {
                $state = Cache::get($cacheKey.$scanId);
                if (null === $state) {
                    return $this->scanFailure(Freeform::t('The scan expired. Start a new scan.'));
                }
            }

            $task = $state['tasks'][$state['task']] ?? null;
            if ($task) {
                $batch = $scan->scanTask($task, $state['cursor'], $state['maxId'], $state['offset']);
                $state['scanned'] += $batch['scanned'];
                foreach ($batch['results'] as $issue) {
                    if (!empty($issue['informational'])) {
                        $state['info'] = ($state['info'] ?? 0) + 1;
                    } else {
                        ++$state[$issue['skipped'] ? 'skipped' : 'issues'];
                    }
                    if (\count($state['results']) < 100) {
                        $state['results'][] = $issue;
                    }
                }
                $state['cursor'] = $batch['cursor'];
                $state['maxId'] = $batch['maxId'];
                $state['offset'] = $batch['offset'];
                if ($batch['complete']) {
                    ++$state['task'];
                    $state['cursor'] = $state['offset'] = 0;
                    $state['maxId'] = null;
                }
            }
            if (!Cache::put($cacheKey.$scanId, $state, 3600)) {
                return $this->scanFailure(Freeform::t('The scan progress could not be saved. Check the Craft cache configuration.'));
            }

            $links = new ReadinessLinks(allowFileTemplateEdit: Freeform::getInstance()->settings->getSettingsModel()->allowFileTemplateEdit);

            return $this->jsonPayload([
                'scanId' => $scanId,
                'complete' => $state['task'] >= \count($state['tasks']),
                'completedChecks' => $state['task'],
                'totalChecks' => \count($state['tasks']),
                'scanned' => $state['scanned'],
                'issues' => $state['issues'],
                'skipped' => $state['skipped'],
                'info' => $state['info'] ?? 0,
                'truncated' => $state['issues'] + $state['skipped'] + ($state['info'] ?? 0) > \count($state['results']),
                'results' => array_map(static function (array $issue) use ($kind, $links): array {
                    $context = $issue['context'];
                    $message = match (true) {
                        $kind === 'queue' && isset($context['job']) => 'Queue job {job}: {message}',
                        $kind === 'queue' => '{message}',
                        $kind === 'integrations' && isset($context['form'], $context['integrationName']) => 'Form “{form}”, integration “{integrationName}” (ID {integration}): {message}',
                        $kind === 'integrations' && isset($context['integrationName']) => 'Integration “{integrationName}” (ID {integration}): {message}',
                        $kind === 'integrations' => 'Integration {integration}: {message}',
                        $kind === 'notifications' && isset($context['notificationName']) => 'Form “{form}”, notification “{notificationName}” (ID {notification}): {message}',
                        $kind === 'notifications' => 'Form “{form}”, notification {notification}: {message}',
                        isset($context['asset']) => 'Form “{form}”, field “{field}”, submission {submission}, asset {asset}: {message}',
                        isset($context['submission']) => 'Form “{form}”, field “{field}”, submission {submission}: {message}',
                        default => 'Form “{form}”, field “{field}”: {message}',
                    };

                    $params = $issue['params'] ?? [];
                    if (isset($params['setting'])) {
                        $params['setting'] = Freeform::t($params['setting']);
                    }

                    return [
                        'message' => Freeform::t($message, $context + ['message' => Freeform::t($issue['message'], $params)]),
                        'skipped' => $issue['skipped'],
                        'informational' => $issue['informational'] ?? false,
                        'links' => $links->getLinks($issue, $kind),
                    ];
                }, $state['results']),
            ]);
        } catch (\Throwable $exception) {
            Log::warning('Unable to scan Freeform '.$kind.': '.$exception->getMessage(), ['category' => 'freeform']);

            return $this->scanFailure();
        }
    }

    private function scanFailure(?string $message = null): JsonResponse
    {
        return $this->jsonPayload([
            'error' => $message ?? Freeform::t('The scan could not be completed. Check the Craft logs or ask your developer to investigate.'),
        ], 400);
    }
}
