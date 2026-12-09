<?php

namespace Solspace\Freeform\Events\Export\Notifications;

/**
 * Dispatched before an export notification is deleted. Replaces the legacy `ExportNotificationsService::EVENT_BEFORE_DELETE` Yii event.
 */
class BeforeDeleteEvent extends DeleteEvent {}
