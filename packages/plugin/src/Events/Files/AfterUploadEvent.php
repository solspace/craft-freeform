<?php

namespace Solspace\Freeform\Events\Files;

/**
 * Dispatched after a file has been uploaded.
 *
 * Replaces the legacy `FilesService::EVENT_AFTER_UPLOAD` Yii event.
 */
class AfterUploadEvent extends UploadEvent {}
