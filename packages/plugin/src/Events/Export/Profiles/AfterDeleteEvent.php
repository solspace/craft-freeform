<?php

namespace Solspace\Freeform\Events\Export\Profiles;

/**
 * Dispatched after an export profile has been deleted. Replaces the legacy `ExportProfilesService::EVENT_AFTER_DELETE` Yii event.
 */
class AfterDeleteEvent extends DeleteEvent {}
