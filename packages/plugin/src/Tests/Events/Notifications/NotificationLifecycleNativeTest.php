<?php

namespace Solspace\Freeform\Tests\Events\Notifications;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Notifications\SendListeners\NotificationListener;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Events\Forms\SendNotificationsEvent;
use Solspace\Freeform\Events\Notifications\AfterSaveNotificationEvent;
use Solspace\Freeform\Events\Notifications\AfterSaveWrapperEvent;
use Solspace\Freeform\Events\Notifications\BeforeSaveNotificationEvent;
use Solspace\Freeform\Events\Notifications\BeforeSaveWrapperEvent;
use Solspace\Freeform\Events\Notifications\PrepareNotificationEvent;
use Solspace\Freeform\Events\Notifications\PrepareSendNotificationEvent;
use Solspace\Freeform\Events\Notifications\SaveEvent;
use Solspace\Freeform\Events\Notifications\SaveWrapperEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Jobs\SendNotificationsJob;
use Solspace\Freeform\Library\DataObjects\NotificationTemplate;
use Solspace\Freeform\Notifications\Components\Recipients\RecipientCollection;
use Solspace\Freeform\Notifications\NotificationInterface;
use Solspace\Freeform\Records\Notifications\NotificationWrapperRecord;
use Solspace\Freeform\Records\NotificationTemplateRecord;
use Solspace\Freeform\Services\MailerService;
use Solspace\Freeform\Services\Notifications\NotificationWrappersService;
use Solspace\Freeform\Tests\Helpers\UsesFreeformDispatcher;
use yii\base\Event;

#[CoversClass(PrepareNotificationEvent::class)]
#[CoversClass(NotificationListener::class)]
#[CoversClass(SaveEvent::class)]
#[CoversClass(SaveWrapperEvent::class)]
#[CoversClass(NotificationWrappersService::class)]
#[CoversClass(PrepareSendNotificationEvent::class)]
#[CoversClass(SendNotificationsJob::class)]
class NotificationLifecycleNativeTest extends TestCase
{
    use UsesFreeformDispatcher;

    public function testEventsAreNotYiiBased(): void
    {
        $classes = [
            PrepareNotificationEvent::class,
            SaveEvent::class,
            BeforeSaveNotificationEvent::class,
            AfterSaveNotificationEvent::class,
            SaveWrapperEvent::class,
            BeforeSaveWrapperEvent::class,
            AfterSaveWrapperEvent::class,
            PrepareSendNotificationEvent::class,
        ];

        foreach ($classes as $class) {
            self::assertFalse(is_subclass_of($class, Event::class), $class);
        }

        foreach ([SaveEvent::class, SaveWrapperEvent::class, PrepareSendNotificationEvent::class] as $class) {
            self::assertTrue(is_subclass_of($class, CancelableEvent::class), $class);
        }
    }

    public function testPrepareNotificationListenersCanReplaceTheTemplateAndRecipients(): void
    {
        $replacement = new NotificationTemplate();
        $replacement->name = 'Replacement';
        $notification = $this->createStub(NotificationInterface::class);
        $this->dispatcher->listen(PrepareNotificationEvent::class, static function (PrepareNotificationEvent $event) use ($replacement, $notification): void {
            self::assertSame($notification, $event->getNotification());
            $event->setTemplate($replacement);
            $event->setRecipients(RecipientCollection::fromArray(['team@example.test']));
        });

        $listener = new class extends NotificationListener {
            public function process(SendNotificationsEvent $event, NotificationInterface $notification, ?RecipientCollection $recipients, ?NotificationTemplate $template): array
            {
                return $this->getProcessedRecipientsAndTemplate($event, $notification, $recipients, $template);
            }
        };

        [$recipients, $template] = $listener->process(new SendNotificationsEvent(
            $this->createStub(Form::class),
            $this->createStub(Submission::class),
            $this->createStub(MailerService::class),
        ), $notification, null, null);

        self::assertSame($replacement, $template);
        self::assertSame(['team@example.test'], $recipients->emailsToArray());
    }

    public function testPrepareNotificationDefaultsToAnEmptyRecipientCollection(): void
    {
        $event = new PrepareNotificationEvent($this->createStub(Form::class), $this->createStub(NotificationInterface::class), null);

        self::assertCount(0, $event->getRecipients());
        self::assertNull($event->getTemplate());
        self::assertSame(['form', 'notification', 'recipients', 'template'], $event->fields());
    }

    public function testNotificationSavePhasesAreDispatchedSeparately(): void
    {
        $record = $this->createStub(NotificationTemplateRecord::class);
        $seen = [];
        $this->dispatcher->listen(BeforeSaveNotificationEvent::class, static function (SaveEvent $event) use (&$seen, $record): void {
            $seen[] = ['before', $event->getRecord() === $record, $event->isNew()];
        });
        $this->dispatcher->listen(AfterSaveNotificationEvent::class, static function (SaveEvent $event) use (&$seen): void {
            $seen[] = ['after', $event->isNew()];
        });

        $this->dispatcher->dispatch(new BeforeSaveNotificationEvent($record, true));
        $this->dispatcher->dispatch(new AfterSaveNotificationEvent($record, true));

        self::assertSame([['before', true, true], ['after', true]], $seen);
    }

    public function testWrapperServiceDispatchesBeforeAndAfterPhasesAndCarriesState(): void
    {
        $record = $this->wrapperRecord(saves: true);
        $seen = [];
        $this->dispatcher->listen(BeforeSaveWrapperEvent::class, static function (BeforeSaveWrapperEvent $event) use (&$seen): void {
            $seen[] = 'before';
            $event->isValid = false;
        });
        $this->dispatcher->listen(AfterSaveWrapperEvent::class, static function (AfterSaveWrapperEvent $event) use (&$seen): void {
            $seen[] = ['after', $event->isValid, $event->isNew()];
        });

        self::assertTrue((new NotificationWrappersService())->save($record));
        self::assertSame(['before', ['after', false, true]], $seen);
    }

    public function testWrapperServiceSkipsTheAfterPhaseWhenSavingFails(): void
    {
        $after = 0;
        $this->dispatcher->listen(AfterSaveWrapperEvent::class, static function () use (&$after): void {
            ++$after;
        });

        self::assertFalse((new NotificationWrappersService())->save($this->wrapperRecord(saves: false)));
        self::assertSame(0, $after);
    }

    public function testSendNotificationsJobDispatchesPrepareEventOnCreation(): void
    {
        $jobs = [];
        $this->dispatcher->listen(PrepareSendNotificationEvent::class, static function (PrepareSendNotificationEvent $event) use (&$jobs): void {
            $jobs[] = $event->getJob();
            $event->getJob()->headers = ['X-Custom' => 'yes'];
        });

        $job = new SendNotificationsJob(['formId' => 4, 'siteId' => 1]);

        self::assertSame([$job], $jobs);
        self::assertSame(['X-Custom' => 'yes'], $job->headers);
    }

    private function wrapperRecord(bool $saves): NotificationWrapperRecord
    {
        $record = $this->getMockBuilder(NotificationWrapperRecord::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['validate', 'save'])
            ->getMock()
        ;
        $record->method('validate')->willReturn(true);
        $record->method('save')->willReturn($saves);
        $record->id = 12;

        return $record;
    }
}
