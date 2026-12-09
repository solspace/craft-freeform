<?php

namespace Solspace\Freeform\Bundles\Integrations;

use Solspace\Freeform\Bundles\Integrations\Providers\IntegrationLoggerProvider;
use Solspace\Freeform\Events\Integrations\CrmIntegrations\ProcessValueEvent;
use Solspace\Freeform\Events\Integrations\FailedRequestEvent;
use Solspace\Freeform\Fields\Implementations\Pro\DatetimeField;
use Solspace\Freeform\Library\Bundles\BundleLoader;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\ResourceUrlHelper;
use Solspace\Freeform\Library\Integrations\DataObjects\FieldObject;
use Solspace\Freeform\Library\Integrations\OwnsValueProcessingInterface;

class IntegrationsBundle extends FeatureBundle
{
    public function __construct(
        private IntegrationLoggerProvider $loggerProvider,
        ?FreeformDispatcher $dispatcher = null,
    ) {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(ProcessValueEvent::class, [$this, 'processValue'])
        ;

        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(FailedRequestEvent::class, [$this, 'logException'])
        ;

        $path = ResourceUrlHelper::alias('@freeform/Integrations');
        BundleLoader::loadBundles($path);
    }

    public function processValue(ProcessValueEvent $event): void
    {
        // Class-specific processors previously ran first and flagged the event as handled.
        if ($event->handled || $event->getIntegration() instanceof OwnsValueProcessingInterface) {
            return;
        }

        $integrationField = $event->getIntegrationField();
        $freeformField = $event->getFreeformField();
        $value = $event->getValue();

        if (FieldObject::TYPE_ARRAY !== $integrationField->getType() && \is_array($value)) {
            $value = implode(', ', $value);
        }

        if (\is_string($value)) {
            $value = trim($value);
        }

        switch ($integrationField->getType()) {
            case FieldObject::TYPE_ARRAY:
                if (!\is_array($value)) {
                    if (!empty($value)) {
                        $value = [$value];
                    } else {
                        $value = [];
                    }
                }

                $event->setValue($value);

                break;

            case FieldObject::TYPE_NUMERIC:
                $event->setValue((int) preg_replace('/\D/', '', $value) ?: '');

                break;

            case FieldObject::TYPE_FLOAT:
                $event->setValue((float) preg_replace('/[^0-9,.]/', '', $value) ?: '');

                break;

            case FieldObject::TYPE_DATE:
                if ($freeformField instanceof DatetimeField) {
                    $carbon = $freeformField->getCarbon();
                    if ($carbon) {
                        $event->setValue($carbon->toDateString());
                    }
                }

                break;

            case FieldObject::TYPE_DATETIME:
                if ($freeformField instanceof DatetimeField) {
                    $carbon = $freeformField->getCarbon();
                    if ($carbon) {
                        $event->setValue($carbon->toAtomString());
                    }
                }

                break;

            case FieldObject::TYPE_TIMESTAMP:
            case FieldObject::TYPE_MICROTIME:
                if ($freeformField instanceof DatetimeField) {
                    $carbon = $freeformField->getCarbonUtc();
                    if ($carbon) {
                        if (DatetimeField::DATETIME_TYPE_DATE === $freeformField->getDateTimeType()) {
                            $carbon->setTime(0, 0);
                        }

                        $timestamp = $carbon->getTimestamp();
                        if (FieldObject::TYPE_MICROTIME === $integrationField->getType()) {
                            $timestamp *= 1000;
                        }

                        $event->setValue($timestamp);
                    }
                }

                break;

            case FieldObject::TYPE_BOOLEAN:
                $event->setValue((bool) $value);

                break;

            case FieldObject::TYPE_STRING:
            default:
                $event->setValue((string) $value);

                break;
        }
    }

    public function logException(FailedRequestEvent $event): void
    {
        if ($event->backgroundCheck || $event->isRetry() || !$event->isValid) {
            return;
        }

        $form = $event->getForm();
        $integration = $event->getIntegration();
        $logger = $this->loggerProvider->getLogger($integration);
        $exception = $event->getException();

        $message = $exception->getMessage();

        $context = [
            'activityRecorded' => true,
            'integration' => $integration->getHandle(),
            'exception' => $exception,
        ];

        if ($form) {
            $context['form'] = $form->getHandle();
        }

        $logger->error($message, $context);
    }
}
