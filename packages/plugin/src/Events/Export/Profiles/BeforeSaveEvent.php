<?php

namespace Solspace\Freeform\Events\Export\Profiles;

/**
 * Dispatched before an export profile is saved. Replaces the legacy `ExportProfilesService::EVENT_BEFORE_SAVE` Yii event.
 */
class BeforeSaveEvent extends SaveEvent {}
