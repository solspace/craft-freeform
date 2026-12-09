<?php

namespace Solspace\Freeform\Bundles\Fields\Validation;

use Solspace\Freeform\Bundles\Fields\Validation\Helpers\FileUploadValidationHelper;
use Solspace\Freeform\Events\Fields\ValidateEvent;
use Solspace\Freeform\Fields\Implementations\Pro\FileDragAndDropField;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Services\FilesService;
use Solspace\Freeform\Services\SampleFileService;

class FileDragAndDropUploadValidation extends FeatureBundle
{
    /**
     * Cache for handles meant for preventing duplicate file uploads when calling::validate() and::uploadFile()
     * Stores the assetID once as value for handle key.
     */
    private static array $filesUploaded = [];

    /**
     * Contains any errors for a given upload field.
     */
    private static array $filesUploadedErrors = [];

    public function __construct(
        private FilesService $filesService,
        private FileUploadValidationHelper $validationHelper,
        private ?SampleFileService $sampleFiles = null,
        ?FreeformDispatcher $dispatcher = null,
    ) {
        $this->sampleFiles ??= new SampleFileService($filesService);
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(ValidateEvent::class, [$this, 'validate'])
        ;
    }

    public function validate(ValidateEvent $event): void
    {
        $field = $event->getField();
        if (!$field instanceof FileDragAndDropField || $field->getParameters()->repeaterSubmissionEdit) {
            return;
        }

        $handle = $field->getHandle();
        $file = FileUploadValidationHelper::getPostedFiles($handle);
        $isUploaded = !empty($file['name']);
        if (!$file) {
            if (\count($field->getValue()) > $field->getFileCount()) {
                $field->addError(Freeform::t('Too many files uploaded'));
            }
            if ($field->isRequired() && empty($field->getValue()) && !$this->sampleFiles->hasSubmittedSample($field)) {
                $field->addError(Freeform::t('This field is required'));
            }

            return;
        }

        $name = $file['name'];
        $tmpName = $file['tmp_name'];
        $size = $file['size'];

        if (\is_array($name)) {
            $field->addError(Freeform::t('Multiple field uploads not supported'));

            return;
        }

        if ($field->isRequired() && !$isUploaded) {
            $field->addError(Freeform::t('This field is required'));
        }

        $validExtensions = $this->filesService->getValidExtensions($field);
        $this->validationHelper->validateFileEntry(
            [
                'name' => $name,
                'tmp_name' => $tmpName,
                'size' => $size,
                'error' => $file['error'] ?? \UPLOAD_ERR_NO_FILE,
                'type' => $file['type'] ?? '',
            ],
            $validExtensions,
            $field->getMaxFileSizeKB(),
            static fn (string $message) => $field->addError($message),
        );
    }
}
