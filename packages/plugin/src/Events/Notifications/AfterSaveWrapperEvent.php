<?php

namespace Solspace\Freeform\Events\Notifications;

/**
 * Dispatched after a notification wrapper record has been saved.
 *
 * Replaces the legacy `NotificationWrappersService::EVENT_AFTER_SAVE` Yii event.
 */
class AfterSaveWrapperEvent extends SaveWrapperEvent {}
