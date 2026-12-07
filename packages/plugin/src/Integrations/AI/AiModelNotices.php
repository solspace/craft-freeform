<?php

namespace Solspace\Freeform\Integrations\AI;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\AI\Anthropic\BaseAnthropicIntegration;
use Solspace\Freeform\Integrations\AI\Gemini\BaseGeminiIntegration;
use Solspace\Freeform\Integrations\AI\OpenAI\BaseOpenAIIntegration;
use Solspace\Freeform\Integrations\AI\xAI\BasexAIIntegration;
use Solspace\Freeform\Library\Activity\ActivityContext;
use Solspace\Freeform\Library\AI\AiModelUnavailableException;

class AiModelNotices
{
    private const WARNING_DAYS = 60;
    private const FAILURE_TTL = 86400;

    // Dates are for the direct provider APIs Freeform uses. Match only published IDs and aliases.
    private const RETIREMENTS = [
        'OpenAI' => [
            ['2026-12-11', 'gpt-6.2-sol', ['gpt-5', 'gpt-5-2025-08-07', 'o3', 'o3-2025-04-16']],
            ['2026-12-11', 'gpt-6.1-terra', ['gpt-5-mini', 'gpt-5-mini-2025-08-07']],
            ['2026-12-11', 'gpt-6-luna', ['gpt-5-nano', 'gpt-5-nano-2025-08-07']],
            ['2026-12-11', null, ['gpt-5-pro', 'gpt-5-pro-2025-10-06', 'o3-pro', 'o3-pro-2025-06-10']],
            ['2027-01-14', 'gpt-6-luna', ['gpt-4o', 'gpt-4o-2024-08-06', 'gpt-4o-2024-11-20', 'gpt-4o-mini', 'gpt-4o-mini-2024-07-18', 'gpt-4.1', 'gpt-4.1-2025-04-14', 'gpt-4.1-mini', 'gpt-4.1-mini-2025-04-14']],
        ],
        'Anthropic' => [
            ['2026-11-30', 'claude-sonnet-5-5', ['claude-sonnet-4-5', 'claude-sonnet-4-5-20250929']],
            ['2027-01-22', 'claude-opus-5-5', ['claude-opus-4-5', 'claude-opus-4-5-20251101']],
        ],
    ];

    private const SOURCES = [
        'OpenAI' => 'https://developers.openai.com/api/docs/deprecations',
        'Anthropic' => 'https://platform.claude.com/docs/en/about-claude/model-deprecations',
    ];

    public static function retirement(?string $date, ?\DateTimeImmutable $today = null): ?string
    {
        if (null === $date || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts) || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return null;
        }

        $today ??= new \DateTimeImmutable('today', new \DateTimeZone('UTC'));
        if ($date <= $today->format('Y-m-d')) {
            return 'retired';
        }

        return $date <= $today->modify('+'.self::WARNING_DAYS.' days')->format('Y-m-d') ? 'retiring' : null;
    }

    public static function registry(?\DateTimeImmutable $today = null): array
    {
        $notices = [];
        foreach (self::RETIREMENTS as $provider => $entries) {
            foreach ($entries as [$date, $replacement, $models]) {
                $status = self::retirement($date, $today);
                if (null === $status) {
                    continue;
                }

                foreach ($models as $model) {
                    $notices[$provider][$model] = [
                        'status' => $status,
                        'date' => $date,
                        'replacement' => $replacement,
                        'source' => self::SOURCES[$provider],
                    ];
                }
            }
        }

        return $notices;
    }

    public function recordReplacement(AiIntegrationInterface $integration, string $previousModel): void
    {
        try {
            $provider = $this->provider($integration);
            $replacementModel = $integration->getModel();
            if (null === $provider || !self::replacesRetiringModel($provider, $previousModel, $replacementModel)
                || $this->recentlyRejected($integration, $replacementModel)) {
                return;
            }

            Freeform::getInstance()->get('activity')->record('ai-model-replaced', metadata: [
                'integrationId' => $integration->getId(),
                'previousModel' => $previousModel,
                'replacementModel' => $replacementModel,
            ]);
        } catch (\Throwable) {
            // Activity recording is best-effort and must not affect the saved integration.
        }
    }

    public static function replacesRetiringModel(string $provider, string $previousModel, string $replacementModel, ?\DateTimeImmutable $today = null): bool
    {
        $notices = self::registry($today)[$provider] ?? [];

        return '' !== trim($replacementModel) && isset($notices[$previousModel]) && !isset($notices[$replacementModel]);
    }

    public function savedNotices(bool $recordActivity = true): array
    {
        $registry = self::registry();
        $notices = [];
        $service = Freeform::getInstance()->integrations;
        foreach ($service->getAllIntegrations(Type::TYPE_AI) as $record) {
            $integration = $record->getIntegrationObject();
            if (!$integration instanceof AiIntegrationInterface || !$integration->isEnabled()) {
                continue;
            }

            $type = $integration->getTypeDefinition();
            $provider = $this->provider($integration);
            if (null === $provider) {
                continue;
            }

            $model = $integration->getModel();
            $notice = $registry[$provider][$model] ?? null;
            if ($notice && $recordActivity) {
                $this->logRetirement($integration, $notice);
            }
            if ('retired' !== ($notice['status'] ?? null) && $this->recentlyRejected($integration, $model)) {
                $notice = ['status' => 'unavailable'];
            }

            if ($notice) {
                $notices[] = $notice + [
                    'id' => $integration->getId(),
                    'name' => $integration->getName(),
                    'provider' => $provider,
                    'model' => $model,
                    'path' => 'integrations/ai/'.$type->shortName.'/'.$integration->getId(),
                ];
            }
        }

        return $notices;
    }

    public function request(
        AiIntegrationInterface $integration,
        Client $client,
        string $systemPrompt,
        string $userContent,
        array $options,
        string $operation,
        ?int $formId = null,
    ): string {
        // Other integrations and existing background jobs keep their normal request behavior.
        $provider = $this->provider($integration);
        if (null === $provider || !empty($options['response_id'])) {
            return $integration->processAiRequest($client, $systemPrompt, $userContent, $options);
        }

        $model = $options['model'] ?? $integration->getModel();
        $notice = self::registry()[$provider][$model] ?? null;
        if ($notice && $model === $integration->getModel()) {
            $this->logRetirement($integration, $notice);
        }

        try {
            $result = $integration->processAiRequest($client, $systemPrompt, $userContent, $options);
        } catch (RequestException $exception) {
            if (!self::isModelRejection($exception, $model)) {
                throw $exception;
            }

            $this->recordRejection($integration, $model, $operation, $formId);

            // Discard the raw provider response and exception graph.
            throw new AiModelUnavailableException(Freeform::t('The AI provider rejected the selected model. Review the model and account access in Freeform Integrations.'));
        }

        try {
            if ($this->recentlyRejected($integration, $model)) {
                \Craft::$app->getCache()->delete($this->failureKey($integration, $model));
            }
        } catch (\Throwable) {
            // Status tracking must not interrupt a successful AI request.
        }

        return $result;
    }

    public static function isModelRejection(RequestException $exception, string $model): bool
    {
        $response = $exception->getResponse();
        if (!$response || !\in_array($response->getStatusCode(), [400, 403, 404, 410, 422], true)) {
            return false;
        }

        $body = $response->getBody();
        if (!$body->isSeekable()) {
            return false;
        }

        try {
            $position = $body->tell();

            try {
                $body->rewind();
                $json = $body->read(16384);
            } finally {
                $body->seek($position);
            }
        } catch (\RuntimeException) {
            return false;
        }
        $error = json_decode($json, true)['error'] ?? null;
        if (!\is_array($error)) {
            return false;
        }
        if (\in_array($error['code'] ?? null, ['model_not_found', 'model_unavailable', 'model_not_available', 'invalid_model', 'model_deprecated', 'model_retired'], true)) {
            return true;
        }

        // Some providers return a generic error code with an explicit model rejection.
        $message = $error['message'] ?? null;
        $id = str_starts_with($model, 'models/') ? substr($model, 7) : $model;

        return '' !== $id && \is_string($message)
            && preg_match('/(?<![\w.:-])'.preg_quote($id, '/').'(?![\w.:-])/i', $message)
            && preg_match('/not found|does not exist|not (?:available|supported)|do not have access|does not have access|retired|decommissioned|deprecated/i', $message);
    }

    private function logRetirement(AiIntegrationInterface $integration, array $notice): void
    {
        $status = $notice['status'];
        $date = $notice['date'];
        $model = $integration->getModel();
        $key = $this->integrationKey($integration, $model);
        $this->log(
            $integration,
            $model,
            'retirement:'.$key.':'.$status.':'.$date,
            31536000,
            'retired' === $status ? ActivityContext::AI_MODEL_RETIRED : ActivityContext::AI_MODEL_RETIRING,
            'retired' === $status ? 'retired on '.$date : 'is scheduled to retire on '.$date,
        );
    }

    private function recordRejection(AiIntegrationInterface $integration, string $model, string $operation, ?int $formId): void
    {
        try {
            \Craft::$app->getCache()->set($this->failureKey($integration, $model), true, self::FAILURE_TTL);
        } catch (\Throwable) {
            // The request error must still reach its caller when the cache is unavailable.
        }

        $this->log(
            $integration,
            $model,
            'failure:'.$this->integrationKey($integration, $model).':'.$operation.':'.$formId,
            3600,
            ActivityContext::AI_MODEL_UNAVAILABLE,
            'was rejected by the provider',
            $operation,
            $formId,
        );
    }

    private function log(AiIntegrationInterface $integration, string $model, string $key, int $interval, int $reason, string $detail, ?string $operation = null, ?int $formId = null): void
    {
        try {
            $key = 'freeform:ai-model:'.hash('sha256', $key);
            if (Freeform::isLockedWithGuard($key, $key, $interval)) {
                return;
            }

            $safeId = preg_match('/^(?!sk[-_]|AIza|xai[-_]|gh[pousr]_)[a-z0-9][a-z0-9_.:\/-]{0,159}$/iD', $model) ? $model : '(custom model)';
            $message = \sprintf('%s model %s %s. Review the selection in Freeform Integrations.', $this->provider($integration), $safeId, $detail);
            $context = [
                'activityReason' => $reason,
                'activityIntegrationId' => $integration->getId(),
                'activityFormId' => $formId,
                'operation' => $operation,
            ];
            $logger = Freeform::getInstance()->logger->getLogger('ai', 'freeform-integrations.log');
            $logger->log(ActivityContext::AI_MODEL_UNAVAILABLE === $reason ? 'error' : 'warning', $message, $context);
        } catch (\Throwable) {
            // Diagnostics must not change the outcome of an AI request or an integration save.
        }
    }

    private function recentlyRejected(AiIntegrationInterface $integration, string $model): bool
    {
        try {
            return true === \Craft::$app->getCache()->get($this->failureKey($integration, $model));
        } catch (\Throwable) {
            return false;
        }
    }

    private function failureKey(AiIntegrationInterface $integration, string $model): array
    {
        return ['freeform-ai-model-unavailable', $this->integrationKey($integration, $model), hash('sha256', $integration->getApiKey())];
    }

    private function integrationKey(AiIntegrationInterface $integration, string $model): string
    {
        return hash('sha256', $this->provider($integration).'|'.$integration->getId().'|'.$model);
    }

    private function provider(AiIntegrationInterface $integration): ?string
    {
        return match (true) {
            $integration instanceof BaseOpenAIIntegration => 'OpenAI',
            $integration instanceof BaseAnthropicIntegration => 'Anthropic',
            $integration instanceof BaseGeminiIntegration => 'Gemini',
            $integration instanceof BasexAIIntegration => 'xAI',
            default => null,
        };
    }
}
