<?php

namespace Solspace\Freeform\Bundles\Form\SaveForm;

use Solspace\Freeform\Bundles\Form\SaveForm\Events\LoadFormEvent;
use Solspace\Freeform\Events\Forms\AfterSubmitEvent;
use Solspace\Freeform\Events\Forms\RegisterContextEvent;
use Solspace\Freeform\Events\Forms\SubmitEvent;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\EncryptionHelper;
use Solspace\Freeform\Models\Eloquent\SavedFormRepository;
use Solspace\Freeform\Records\SavedFormRecord;

class LoadSavedForm extends FeatureBundle
{
    /**
     * @deprecated 6.0.0 Listen for {@see LoadFormEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_FORM_LOADED = 'form-loaded';

    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(RegisterContextEvent::class, [$this, 'loadSavedForm'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(AfterSubmitEvent::class, [$this, 'handleFinalizeForm'])
        ;
    }

    public static function getPriority(): int
    {
        return 900;
    }

    public function loadSavedForm(RegisterContextEvent $event): void
    {
        $form = $event->getForm();

        if (SaveFormsHelper::isLoaded($form)) {
            return;
        }

        [$key, $token] = SaveFormsHelper::getTokens($form);
        if (!$key || !$token) {
            return;
        }

        $record = $this->findSavedForm((int) $form->getId(), $token);
        if (!$record) {
            return;
        }

        $encryptionKey = SaveForm::getEncryptionKey($key);

        $payload = $record->payload;
        $decrypted = EncryptionHelper::decryptByKey($encryptionKey, $payload);

        $json = json_decode($decrypted, true);
        $properties = $json['properties'] ?? [];
        $attributes = $json['attributes'] ?? [];

        unset($attributes['method']);

        $properties[SaveFormsHelper::BAG_KEY_LOADED] = true;

        $form->getAttributes()->merge($attributes);
        $form->getProperties()->merge($properties);

        app(FreeformDispatcher::class)->dispatch(new LoadFormEvent($form));
    }

    public function handleFinalizeForm(SubmitEvent $event): void
    {
        $form = $event->getForm();

        [$key, $token] = SaveFormsHelper::getTokens($form);
        if (!$key || !$token) {
            return;
        }

        $record = $this->findSavedForm((int) $form->getId(), $token);
        if (!$record) {
            return;
        }

        $record->delete();
        $form->getProperties()->remove(SaveFormsHelper::BAG_KEY_SAVED_SESSION);
    }

    private function findSavedForm(int $formId, string $token): ?SavedFormRecord
    {
        [$resolved, $row] = SavedFormRepository::gate()->attempt(
            static fn (SavedFormRepository $repository): ?array => $repository->findRowByFormIdAndToken($formId, $token),
            __METHOD__,
        );
        if ($resolved) {
            return $row ? SavedFormRecord::fromRow($row) : null;
        }

        return SavedFormRecord::findOne(['formId' => $formId, 'token' => $token]);
    }
}
