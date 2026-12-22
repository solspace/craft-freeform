<?php

namespace Solspace\Freeform\Integrations\AI;

use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Bundles\Integrations\Providers\FormIntegrationsProvider;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\Integrations\ProcessPostedValuesEvent;
use Solspace\Freeform\Events\Integrations\RegisterIntegrationTypesEvent;
use Solspace\Freeform\Events\Submissions\ProcessSubmissionEvent;
use Solspace\Freeform\Integrations\AI\Fields\AiField;
use Solspace\Freeform\Jobs\FormJobInterface;
use Solspace\Freeform\Jobs\FreeformQueueHandler;
use Solspace\Freeform\Jobs\ProcessAiFieldsJob;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Helpers\ClassMapHelper;
use Solspace\Freeform\Services\Ai\AiService;
use Solspace\Freeform\Services\Integrations\IntegrationsService;
use Solspace\Freeform\Services\SettingsService;
use yii\base\Event;

class AiBundle extends FeatureBundle
{
    public function __construct(
        private AiService $aiService,
        private FormIntegrationsProvider $formIntegrationsProvider,
        private FreeformQueueHandler $queueHandler,
        private SettingsService $settingsService,
    ) {
        Event::on(
            IntegrationsService::class,
            IntegrationsService::EVENT_REGISTER_INTEGRATION_TYPES,
            [$this, 'registerTypes']
        );

        Event::on(
            FormJobInterface::class,
            FormJobInterface::EVENT_PROCESS_POSTED_DATA,
            [$this, 'addAiValuesToJobPostedData']
        );

        Event::on(
            Submission::class,
            Submission::EVENT_PROCESS_SUBMISSION,
            [$this, 'handleIntegrations']
        );
    }

    public static function getPriority(): int
    {
        return 100;
    }

    public static function isProOnly(): bool
    {
        return false;
    }

    public function registerTypes(RegisterIntegrationTypesEvent $event): void
    {
        $path = \Craft::getAlias('@freeform/Integrations/AI');
        $classMap = ClassMapHelper::getMap($path);

        $event->addType(new Type(
            name: 'AI',
            type: Type::TYPE_AI,
        ));

        foreach (array_keys($classMap) as $class) {
            $event->addType($class);
        }
    }

    public function addAiValuesToJobPostedData(ProcessPostedValuesEvent $event): void
    {
        $form = $event->getForm();
        $submission = $event->getSubmission();

        if (!$form || !$submission) {
            return;
        }

        $submissionValues = $submission->getFormFieldValues();

        $fields = $form->getLayout()->getFields(AiField::class);
        foreach ($fields as $field) {
            $value = $submissionValues[$field->getHandle()] ?? null;
            if (null !== $value) {
                $event->set($field->getHandle(), $value);
            }
        }
    }

    public function handleIntegrations(ProcessSubmissionEvent $event): void
    {
        if (!$event->isValid) {
            return;
        }

        $form = $event->getForm();
        if ($form->isDisabled()->api) {
            return;
        }

        if (!$form->getLayout()->getFields()->hasFieldOfClass(AiField::class)) {
            return;
        }

        $settingsPriority = $this->settingsService->getQueuePriority();
        $priority = null !== $settingsPriority ? $settingsPriority - 20 : 100;

        $submission = $event->getSubmission();
        $job = new ProcessAiFieldsJob([
            'formId' => $form->getId(),
            'siteId' => $submission->siteId ?? $form->getSiteId(),
            'submissionId' => $submission->id,
            'postedData' => $submission->getFormFieldValues(),
        ]);
        $enqueue = $this->queueHandler->executeOrDeferAiFieldsJob($job, $form, $submission, $priority);
        if ($enqueue) {
            $event->deferAiFieldsJob($job, $enqueue);
        }
    }
}
