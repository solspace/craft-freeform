<?php

namespace Solspace\Freeform\Events\Export\Notifications;

/**
 * Dispatched after an export notification has been deleted. Replaces the legacy `ExportNotificationsService::EVENT_AFTER_DELETE` Yii event.
 */
class AfterDeleteEvent extends DeleteEvent {}
