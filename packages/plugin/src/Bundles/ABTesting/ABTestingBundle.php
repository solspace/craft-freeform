<?php

namespace Solspace\Freeform\Bundles\ABTesting;

use Solspace\Freeform\Events\FormEventInterface;
use Solspace\Freeform\Events\Forms\AfterSubmitEvent;
use Solspace\Freeform\Events\Forms\AfterValidateEvent;
use Solspace\Freeform\Events\Forms\AttachFormAttributesEvent;
use Solspace\Freeform\Events\Forms\SubmitEvent;
use Solspace\Freeform\Events\Forms\ValidationEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Models\Eloquent\AbTestRepository;
use Solspace\Freeform\Records\AbTests\AbTestStatisticsRecord;
use Solspace\Freeform\Records\AbTests\AbTestVariantRecord;

/**
 * Craft 6 controller for: `Http\Controllers\AbTesting\StatisticsTrackerController` + `routes/web.php`.
 * Yii StatisticsTracker deleted; UrlManager rules removed.
 */
class ABTestingBundle extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(AttachFormAttributesEvent::class, [$this, 'attachAttribute'])
        ;

        ($dispatcher ?? app(FreeformDispatcher::class))
            ->once(AfterSubmitEvent::class, [$this, 'registerSubmit'])
        ;

        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(AfterValidateEvent::class, [$this, 'registerFailedSubmit'])
        ;
    }

    public function attachAttribute(AttachFormAttributesEvent $event): void
    {
        [, $variant, $sessionId] = $this->getFormAndVariant($event);
        if (!$variant || !$sessionId) {
            return;
        }

        $form = $event->getForm();
        $attributes = $form->getAttributes();

        $attributes->replace('data-ab-test', $sessionId);
    }

    public function registerTest(FormEventInterface $event): void
    {
        [$form, $variant, $sessionId] = $this->getFormAndVariant($event);
        if (!$form || !$variant || !$sessionId) {
            return;
        }

        $exists = AbTestStatisticsRecord::find()
            ->where([
                'formId' => $form->getId(),
                'abTestId' => $variant->abTestId,
                'abVariantId' => $variant->id,
                'sessionId' => $sessionId,
            ])
            ->count()
        ;

        if ($exists) {
            return;
        }

        $record = new AbTestStatisticsRecord();
        $record->formId = $form->getId();
        $record->abTestId = $variant->abTestId;
        $record->abVariantId = $variant->id;
        $record->status = AbTestStatisticsRecord::STATUS_SERVED;
        $record->sessionId = $sessionId;
        if (AbTestRepository::isAvailable()) {
            $row = (new AbTestRepository())->createStatisticsRow([
                'formId' => (int) $record->formId,
                'abTestId' => (int) $record->abTestId,
                'abVariantId' => (int) $record->abVariantId,
                'status' => $record->status,
                'sessionId' => $record->sessionId,
            ]);
            AbTestStatisticsRecord::hydrateFromRow($record, $row);
        } else {
            $record->save();
        }
    }

    public function registerSubmit(SubmitEvent $event): void
    {
        [$form, $variant, $sessionId] = $this->getFormAndVariant($event);
        if (!$form || !$variant || !$sessionId) {
            return;
        }

        $record = AbTestStatisticsRecord::findOne([
            'abTestId' => $variant->abTestId,
            'abVariantId' => $variant->id,
            'formId' => $form->getId(),
            'sessionId' => $sessionId,
        ]);

        if (!$record) {
            return;
        }

        $record->status = AbTestStatisticsRecord::STATUS_COMPLETED;
        $record->lastError = null;
        if (AbTestRepository::isAvailable()) {
            $row = (new AbTestRepository())->updateStatisticsRow((int) $record->id, [
                'status' => $record->status,
                'lastError' => $record->lastError,
            ]);
            if ($row) {
                AbTestStatisticsRecord::hydrateFromRow($record, $row);
            }
        } else {
            $record->save();
        }
    }

    public function registerFailedSubmit(ValidationEvent $event): void
    {
        [$form, $variant, $sessionId] = $this->getFormAndVariant($event);
        if (!$form || !$variant || !$sessionId) {
            return;
        }

        if (!$form->hasErrors()) {
            return;
        }

        $record = AbTestStatisticsRecord::findOne([
            'abTestId' => $variant->abTestId,
            'abVariantId' => $variant->id,
            'formId' => $form->getId(),
            'sessionId' => $sessionId,
        ]);

        if (!$record) {
            return;
        }

        $error = [
            'errors' => $form->getFieldErrors(),
            'formErrors' => $form->getErrors(),
        ];

        $record->status = AbTestStatisticsRecord::STATUS_FAILED;
        $record->lastError = json_encode($error);
        if (AbTestRepository::isAvailable()) {
            $row = (new AbTestRepository())->updateStatisticsRow((int) $record->id, [
                'status' => $record->status,
                'lastError' => $record->lastError,
            ]);
            if ($row) {
                AbTestStatisticsRecord::hydrateFromRow($record, $row);
            }
        } else {
            $record->save();
        }
    }

    /**
     * @return array{0: null|Form, 1: null|AbTestVariantRecord, 2: null|string}
     */
    private function getFormAndVariant(FormEventInterface $event): array
    {
        $form = $event->getForm();
        $abTest = $form->getProperties()->get('abTest');
        if (!$abTest) {
            return [null, null, null];
        }

        $variantUid = $abTest['variant'] ?? null;
        $sessionId = $abTest['sessionId'] ?? null;

        if (!$variantUid || !$sessionId) {
            return [null, null, null];
        }

        $variant = AbTestVariantRecord::findOne(['uid' => $variantUid]);
        if (!$variant) {
            return [null, null, null];
        }

        return [$form, $variant, $sessionId];
    }
}
