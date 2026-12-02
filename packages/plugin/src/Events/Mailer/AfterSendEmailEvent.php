<?php

namespace Solspace\Freeform\Events\Mailer;

/**
 * Dispatched after an email has been handed off to the mailer.
 *
 * Replaces the legacy `MailerService::EVENT_AFTER_SEND` Yii event.
 */
class AfterSendEmailEvent extends SendEmailEvent {}
