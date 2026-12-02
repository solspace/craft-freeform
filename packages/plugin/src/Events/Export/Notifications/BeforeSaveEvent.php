<?php

namespace Solspace\Freeform\Events\Export\Notifications;

/**
 * Dispatched before an export notification is saved. Replaces the legacy `ExportNotificationsService::EVENT_BEFORE_SAVE` Yii event.
 */
class BeforeSaveEvent extends SaveEvent {}
