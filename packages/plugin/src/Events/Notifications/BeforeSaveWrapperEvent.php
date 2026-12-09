<?php

namespace Solspace\Freeform\Events\Notifications;

/**
 * Dispatched before a notification wrapper record is saved.
 *
 * Replaces the legacy `NotificationWrappersService::EVENT_BEFORE_SAVE` Yii event.
 */
class BeforeSaveWrapperEvent extends SaveWrapperEvent {}
