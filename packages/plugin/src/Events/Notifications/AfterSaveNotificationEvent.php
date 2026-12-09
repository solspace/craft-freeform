<?php

namespace Solspace\Freeform\Events\Notifications;

/**
 * Dispatched after a notification template record has been saved.
 *
 * Replaces the legacy `NotificationsServiceInterface::EVENT_AFTER_SAVE` Yii event.
 */
class AfterSaveNotificationEvent extends SaveEvent {}
