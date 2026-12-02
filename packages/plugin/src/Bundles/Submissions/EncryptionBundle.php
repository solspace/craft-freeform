<?php

namespace Solspace\Freeform\Bundles\Submissions;

use CraftCms\Cms\Element\Queries\Events\ElementHydrating;
use Illuminate\Support\Facades\Event as SoftEvent;
use Solspace\Freeform\Events\Submissions\ProcessFieldValueEvent;
use Solspace\Freeform\Fields\Interfaces\EncryptionInterface;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\EncryptionHelper;

class EncryptionBundle extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(ProcessFieldValueEvent::class, [$this, 'encrypt'])
        ;

        // Craft 6 implementation mirroring Yii ElementQuery::EVENT_BEFORE_POPULATE_ELEMENT.
        SoftEvent::listen(ElementHydrating::class, [$this, 'decrypt']);
    }

    public function encrypt(ProcessFieldValueEvent $event): void
    {
        $field = $event->getField();
        $value = $event->getValue();

        if ($this->plugin()->edition()->isBelow(Freeform::EDITION_PRO) || !$field instanceof EncryptionInterface || !$field->isEncrypted() || !$value) {
            return;
        }

        $key = EncryptionHelper::getKey($field->getForm()->getUid());
        $value = EncryptionHelper::encrypt($key, $value);

        $event->setValue($value);
    }

    public function decrypt(ElementHydrating $event): void
    {
        // Submission rows carry formId; other element types skip.
        if (!isset($event->row['formId'])) {
            return;
        }

        $form = Freeform::getInstance()->forms->getFormById($event->row['formId']);
        if (!$form) {
            return;
        }

        $key = EncryptionHelper::getKey($form->getUid());

        foreach ($event->row as $field => $value) {
            $event->row[$field] = EncryptionHelper::decrypt($key, $value);
        }
    }
}
