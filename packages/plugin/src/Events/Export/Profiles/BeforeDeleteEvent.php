<?php

namespace Solspace\Freeform\Events\Export\Profiles;

/**
 * Dispatched before an export profile is deleted. Replaces the legacy `ExportProfilesService::EVENT_BEFORE_DELETE` Yii event.
 */
class BeforeDeleteEvent extends DeleteEvent {}
