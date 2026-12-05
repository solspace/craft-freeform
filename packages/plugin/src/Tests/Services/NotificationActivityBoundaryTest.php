<?php

namespace Solspace\Freeform\Tests\Services;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Notifications\Providers\NotificationsProvider;
use Solspace\Freeform\Bundles\Notifications\SendListeners\AdminNotifications;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\Forms\SendNotificationsEvent;
use Solspace\Freeform\Events\Notifications\PrepareNotificationEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Jobs\FreeformQueueHandler;
use Solspace\Freeform\Library\Activity\ActivityContext;
use Solspace\Freeform\Library\DataObjects\DisabledFunctionality;
use Solspace\Freeform\Library\DataObjects\NotificationTemplate;
use Solspace\Freeform\Notifications\Components\Recipients\RecipientCollection;
use Solspace\Freeform\Notifications\NotificationInterface;
use Solspace\Freeform\Notifications\Types\Admin\Admin;
use Solspace\Freeform\Services\MailerService;
use yii\base\Event;

#[CoversNothing]
class NotificationActivityBoundaryTest extends TestCase
{
    #[TestWith(['absent', null])]
    #[TestWith(['missing-template', ActivityContext::MAIL_TEMPLATE_MISSING])]
    #[TestWith(['missing-recipients', ActivityContext::MAIL_NO_RECIPIENTS])]
    #[TestWith(['suppressed-by-hook', null])]
    public function testOnlyMisconfiguredNotificationsReportFailures(string $scenario, ?int $reason): void
    {
        $recipients = RecipientCollection::fromArray('missing-recipients' === $scenario ? [] : ['qa@example.test']);
        $notification = $this->createConfiguredStub(Admin::class, [
            'getId' => 3,
            'getRecipients' => $recipients,
            'getTemplate' => 'missing-template' === $scenario ? null : new NotificationTemplate(),
        ]);
        $form = $this->createConfiguredStub(Form::class, ['getId' => 12, 'isDisabled' => new DisabledFunctionality()]);
        $provider = $this->createMock(NotificationsProvider::class);
        $provider->expects(self::once())->method('getByFormAndClass')->with($form, Admin::class)->willReturn('absent' === $scenario ? [] : [$notification]);
        $queue = $this->createMock(FreeformQueueHandler::class);
        $queue->expects(self::never())->method('executeNotificationJob');
        $mailer = $this->createMock(MailerService::class);
        $mailer->expects(self::never())->method('sendEmail');
        $report = $mailer->expects(null === $reason ? self::never() : self::once())->method('reportNotificationFailure');
        if (null !== $reason) {
            $report->with($reason, 12, 42, 3, 1, null, null, null, $form);
        }
        $listener = new AdminNotifications($provider, $queue);
        $submission = $this->createMock(Submission::class);
        $submission->id = 42;
        $submission->expects('absent' === $scenario ? self::never() : self::once())->method('getFormFieldValues')->willReturn([]);
        $suppress = static fn (PrepareNotificationEvent $event) => $event->setRecipients(new RecipientCollection());
        if ('suppressed-by-hook' === $scenario) {
            Event::on(Admin::class, NotificationInterface::PREPARE_NOTIFICATION, $suppress);
        }

        try {
            $listener->sendToRecipients(new SendNotificationsEvent($form, $submission, $mailer, 1));
        } finally {
            Event::off(Form::class, Form::EVENT_SEND_NOTIFICATIONS, [$listener, 'sendToRecipients']);
            Event::off(Admin::class, NotificationInterface::PREPARE_NOTIFICATION, $suppress);
        }
    }
}
