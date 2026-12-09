<?php

namespace Solspace\Freeform\Events\Notifications;

/**
 * Dispatched before a notification template record is saved.
 *
 * Replaces the legacy `NotificationsServiceInterface::EVENT_BEFORE_SAVE` Yii event.
 */
class BeforeSaveNotificationEvent extends SaveEvent {}
