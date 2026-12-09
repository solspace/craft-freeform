<?php

namespace Solspace\Freeform\Events\Submissions;

/**
 * Dispatched before a submission is updated in the CP.
 * Replaces the legacy `SubmissionsController::EVENT_BEFORE_UPDATE` Yii event.
 */
class BeforeUpdateEvent extends UpdateEvent {}
