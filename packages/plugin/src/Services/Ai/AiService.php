<?php

namespace Solspace\Freeform\Services\Ai;

use GuzzleHttp\Client;
use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationClientProvider;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\AI\AiIntegrationInterface;
use Solspace\Freeform\Integrations\AI\AiModelNotices;
use Solspace\Freeform\Integrations\AI\Fields\AiField;
use Solspace\Freeform\Integrations\AI\SolspaceAI\BaseSolspaceAIIntegration;
use Solspace\Freeform\Library\Activity\ActivityContext;
use Solspace\Freeform\Library\AI\AiFieldFailures;
use Solspace\Freeform\Library\AI\AiModelUnavailableException;
use Solspace\Freeform\Services\BaseService;

class AiService extends BaseService
{
    public function __construct(
        private IntegrationClientProvider $clientProvider,
        $config = [],
    ) {
        parent::__construct($config);
    }

    public function processAiFields(Form $form, Submission $submission): void
    {
        if ($submission->isSpam) {
            return;
        }

        $form->setSubmission($submission);

        $fields = $form->getLayout()->getFields()->getList(AiField::class);
        foreach ($fields as $field) {
            $integration = $field->getIntegration();
            if (!$integration || !$integration->isEnabled()) {
                continue;
            }
            $result = $this->processAiField($form, $integration, $field, 6);

            if (null !== $result) {
                $submission->setFormFieldValues([$field->getHandle() => $result], false);
                $form->setFieldValues([$field->getHandle() => $result]);

                if ($submission->id) {
                    if (!$submission->saveFormFields([$field->getHandle()])) {
                        throw new \RuntimeException('Unable to save AI field results before submission processing.');
                    }
                    AiFieldFailures::save($submission->id, $field->getId(), null);
                }
            }
        }
    }

    public function processAiField(Form $form, AiIntegrationInterface $integration, AiField $field, ?int $timeout = null): ?string
    {
        if (!$integration->isEnabled()) {
            return null;
        }

        $context = [
            'form' => $form->getHandle(),
            'field' => $field->getHandle(),
            'activityFormId' => $form->getId(),
            'activitySubmissionId' => $form->getSubmission()?->id,
        ];

        try {
            $client = $this->clientProvider->getAuthorizedClient($integration);
            $result = $this->callAiApi($client, $form, $field, $timeout);
        } catch (AiModelUnavailableException) {
            AiFieldFailures::save($context['activitySubmissionId'], $field->getId(), ActivityContext::AI_MODEL_UNAVAILABLE);

            return null;
        } catch (\Throwable $e) {
            $reason = ActivityContext::integrationFailure($e)['reasonCode'];
            if (ActivityContext::INTEGRATION_FAILED === $reason) {
                $reason = ActivityContext::AI_FAILED;
            }

            Freeform::getInstance()->logger->getLogger('ai')->error(
                'AI processing failed: '.$e->getMessage(),
                $context + ['activityReason' => $reason, 'exception' => $e],
            );
            AiFieldFailures::save($context['activitySubmissionId'], $field->getId(), $reason);

            throw $e;
        }

        if ('' === trim($result)) {
            Freeform::getInstance()->logger->getLogger('ai')->error(
                'The AI provider returned no text for the submission field.',
                $context + ['activityReason' => ActivityContext::AI_EMPTY_RESPONSE],
            );
            AiFieldFailures::save($context['activitySubmissionId'], $field->getId(), ActivityContext::AI_EMPTY_RESPONSE);

            return null;
        }

        return $result;
    }

    private function callAiApi(
        Client $client,
        Form $form,
        AiField $field,
        ?int $timeout = null
    ): string {
        $integration = $field->getIntegration();
        $content = $this->prepareContentForAnalysis($form, $field);
        $systemPrompt = $this->prepareSystemPrompt($field);

        $options = [];
        if (!$integration instanceof BaseSolspaceAIIntegration) {
            $options['model'] = $integration->getModel();
            $options['max_tokens'] = $field->getMaxTokens();
        }

        $integrationTemperature = $integration->getTemperature();
        if (null !== $integrationTemperature) {
            $options['temperature'] = $integrationTemperature;
        }
        if (null !== $timeout) {
            $options['timeout'] = $timeout;
        }

        return (new AiModelNotices())->request($integration, $client, $systemPrompt, $content, $options, 'AI field', $form->getId());
    }

    private function prepareContentForAnalysis(Form $form, $aiField): string
    {
        $fieldsToAnalyze = $aiField->getFieldsToProcess();
        $includeLabels = $aiField->isIncludeFieldLabels();

        $content = [];

        // Handle @all syntax
        if (\in_array('@all', $fieldsToAnalyze)) {
            $fieldsToAnalyze = [];
            foreach ($form->getLayout()->getFields() as $field) {
                if (!$field instanceof AiField) {
                    $fieldsToAnalyze[] = $field->getHandle();
                }
            }
        }

        foreach ($fieldsToAnalyze as $fieldHandle) {
            $field = $form->get($fieldHandle);
            if (!$field) {
                continue;
            }

            $value = $field->getValue();
            if (empty($value)) {
                continue;
            }

            // Convert array values to string
            if (\is_array($value)) {
                $value = implode(', ', $value);
            }

            if ($includeLabels) {
                $content[] = $field->getLabel().': '.$value;
            } else {
                $content[] = $value;
            }
        }

        return implode("\n\n", $content);
    }

    private function prepareSystemPrompt($aiField): string
    {
        $systemPrompt = $aiField->getSystemPrompt();

        if (empty($systemPrompt)) {
            $systemPrompt = 'You are an AI assistant that processes form submissions. Provide a helpful response based on the provided content.';
        }

        return $systemPrompt;
    }
}
