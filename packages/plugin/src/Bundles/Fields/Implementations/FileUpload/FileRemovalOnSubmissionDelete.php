<?php

namespace Solspace\Freeform\Bundles\Fields\Implementations\FileUpload;

use CraftCms\Cms\Support\Facades\Elements;
use Solspace\Freeform\Events\Submissions\AfterDeleteEvent;
use Solspace\Freeform\Fields\Implementations\Pro\RepeaterField;
use Solspace\Freeform\Fields\Interfaces\FileUploadInterface;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class FileRemovalOnSubmissionDelete extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(AfterDeleteEvent::class, [$this, 'removeSubmissionFiles'])
        ;
    }

    public function removeSubmissionFiles(AfterDeleteEvent $event): void
    {
        $submission = $event->getSubmission();
        $fields = $submission->getFieldCollection()->getList(FileUploadInterface::class);

        foreach ($submission->getFieldCollection()->getList(RepeaterField::class) as $repeater) {
            foreach ($repeater->getStoredUploadFields() as $field) {
                foreach ($field->getValue() as $id) {
                    Elements::deleteElementById((int) $id);
                }
            }
        }

        foreach ($fields as $field) {
            $value = $submission->getFormFieldValue($field);

            if (\is_array($value)) {
                foreach ($value as $id) {
                    if (\is_int($id)) {
                        Elements::deleteElementById($id);
                    }
                }
            }
        }
    }
}
