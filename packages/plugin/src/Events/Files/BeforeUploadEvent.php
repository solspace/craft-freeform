<?php

namespace Solspace\Freeform\Events\Files;

/**
 * Dispatched before a file is uploaded. Set `$event->isValid = false` to cancel the upload.
 *
 * Replaces the legacy `FilesService::EVENT_BEFORE_UPLOAD` Yii event.
 */
class BeforeUploadEvent extends UploadEvent {}
