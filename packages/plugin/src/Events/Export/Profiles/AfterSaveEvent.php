<?php

namespace Solspace\Freeform\Events\Export\Profiles;

/**
 * Dispatched after an export profile has been saved. Replaces the legacy `ExportProfilesService::EVENT_AFTER_SAVE` Yii event.
 */
class AfterSaveEvent extends SaveEvent {}
