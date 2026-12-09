<?php

namespace Solspace\Freeform\Events\Export\Notifications;

/**
 * Dispatched after an export notification has been saved. Replaces the legacy `ExportNotificationsService::EVENT_AFTER_SAVE` Yii event.
 */
class AfterSaveEvent extends SaveEvent {}
