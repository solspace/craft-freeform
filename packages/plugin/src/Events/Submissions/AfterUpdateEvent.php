<?php

namespace Solspace\Freeform\Events\Submissions;

/**
 * Dispatched after a submission is updated in the CP.
 * Replaces the legacy `SubmissionsController::EVENT_AFTER_UPDATE` Yii event.
 */
class AfterUpdateEvent extends UpdateEvent {}
