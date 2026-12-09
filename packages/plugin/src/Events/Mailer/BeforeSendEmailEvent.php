<?php

namespace Solspace\Freeform\Events\Mailer;

/**
 * Dispatched before an email is sent. Set `$event->isValid = false` to cancel the email.
 *
 * Replaces the legacy `MailerService::EVENT_BEFORE_SEND` Yii event.
 */
class BeforeSendEmailEvent extends SendEmailEvent {}
