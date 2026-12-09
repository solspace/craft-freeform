<?php

namespace Solspace\Freeform\Tests\Jobs;

use CraftCms\Cms\Site\Data\Site;
use CraftCms\Cms\Site\Sites;
use Illuminate\Contracts\Queue\ShouldQueue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Solspace\Freeform\Bundles\Notifications\Providers\NotificationLoggerProvider;
use Solspace\Freeform\Bundles\Notifications\Providers\NotificationsProvider;
use Solspace\Freeform\Bundles\Rules\RuleValidator;
use Solspace\Freeform\Events\Mailer\RenderEmailEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Form\Layout\FormLayout;
use Solspace\Freeform\Form\Settings\Implementations\GeneralSettings;
use Solspace\Freeform\Form\Settings\Settings as FormSettings;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Jobs\FreeformQueueHandler;
use Solspace\Freeform\Jobs\SendNotificationsJob;
use Solspace\Freeform\Library\Activity\ActivityContext;
use Solspace\Freeform\Library\Collections\FieldCollection;
use Solspace\Freeform\Library\DataObjects\NotificationTemplate;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\IsolatedTwig;
use Solspace\Freeform\Library\Mailing\RetryableNotificationPreparationException;
use Solspace\Freeform\Notifications\Components\Recipients\RecipientCollection;
use Solspace\Freeform\Services\ActivityService;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\MailerService;
use Solspace\Freeform\Services\SettingsService;
use Solspace\Freeform\Library\Mailing\CraftMessageAdapter;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversClass(SendNotificationsJob::class)]
class SendNotificationsJobTest extends TestCase
{
    use UsesCraft6Container;

    #[TestWith([false, true])]
    #[TestWith([true, true])]
    #[TestWith([true, false])]
    #[TestWith([false, true, true])]
    #[TestWith([true, true, true])]
    #[TestWith([false, false, false, true])]
    #[TestWith([true, false, false, true])]
    public function testInlineAndQueuedFailuresUseTypedActivity(bool $queued, bool $hasRecipients, bool $retryable = false, bool $siteDeleted = false): void
    {
        $activity = $this->createMock(ActivityService::class);
        $reason = match (true) {
            $siteDeleted => ActivityContext::MAIL_FORM_RESOLUTION_FAILED,
            $hasRecipients => ActivityContext::MAIL_VARIABLES_FAILED,
            default => ActivityContext::MAIL_NO_RECIPIENTS,
        };
        $siteId = $siteDeleted ? 3 : 2;
        $recover = $queued && $retryable;
        $events = [];
        $activity->expects(self::exactly($recover ? 2 : 1))->method('record')->willReturnCallback(
            static function ($event, $formId, $submissionId, $data) use (&$events, $reason, $hasRecipients, $siteId): void {
                $events[] = $event;
                self::assertSame(12, $formId);
                self::assertSame($hasRecipients ? 0 : 42, $submissionId);
                self::assertSame($siteId, $data['siteId']);
                self::assertSame('email-error' === $event ? $reason : null, $data['reasonCode'] ?? null);
            },
        );

        $settings = $this->createConfiguredStub(SettingsService::class, ['isQueueEnabled' => $queued]);
        $fields = new FieldCollection();
        $layout = $this->createConfiguredStub(FormLayout::class, ['getFields' => $fields]);
        $general = new GeneralSettings();
        $general->submissionTitle = 'Queued test';
        $formSettings = $this->createConfiguredStub(FormSettings::class, ['getGeneral' => $general]);
        $form = $this->createConfiguredStub(Form::class, [
            'getId' => 12, 'getSiteId' => 2, 'getLayout' => $layout, 'getFields' => $fields, 'getSettings' => $formSettings,
        ]);
        $forms = $this->createConfiguredStub(FormsService::class, ['getFormById' => $form]);
        $deliveries = 0;
        $address = 'visitor@example.test';
        $message = $this->createStub(CraftMessageAdapter::class);
        $message->method('setTo')->willReturnSelf();
        $message->method('send')->willReturnCallback(static function () use (&$deliveries): bool {
            ++$deliveries;

            return true;
        });
        $mailer = $this->getMockBuilder(MailerService::class)
            ->setConstructorArgs([$this->createStub(RuleValidator::class), new IsolatedTwig()])
            ->onlyMethods(['compileMessage'])
            ->getMock()
        ;
        $mailer->expects($recover ? self::once() : self::never())->method('compileMessage')->willReturn($message);
        $failPreparation = true;
        app(FreeformDispatcher::class)->listen(RenderEmailEvent::class, static function () use ($retryable, &$failPreparation): void {
            if ($failPreparation) {
                throw $retryable
                    ? new \RuntimeException('Private form answer')
                    : new \TypeError('Private form answer');
            }
        });

        $plugin = $this->createStub(Freeform::class);
        $plugin->method('__get')->willReturnMap([['activity', $activity], ['forms', $forms], ['mailer', $mailer]]);
        app()->instance(Freeform::class, $plugin);
        app()->instance(NotificationsProvider::class, $this->createStub(NotificationsProvider::class));
        app()->instance(NotificationLoggerProvider::class, $this->createConfiguredStub(NotificationLoggerProvider::class, ['getLogger' => new NullLogger()]));

        $primary = new Site(['id' => 1, 'handle' => 'site-1', 'language' => 'en']);
        $secondary = new Site(['id' => 2, 'handle' => 'site-2', 'language' => 'fr']);
        $current = $primary;
        $sites = $this->createStub(Sites::class);
        $sites->method('getCurrentSite')->willReturnCallback(static function () use (&$current): Site {
            return $current;
        });
        $sites->method('getSiteById')->willReturnCallback(static fn (int $id): ?Site => match ($id) {
            1 => $primary,
            2 => $secondary,
            default => null,
        });
        $sites->method('setCurrentSite')->willReturnCallback(static function (int|Site $site) use (&$current, $primary, $secondary): void {
            $current = $site instanceof Site ? $site : (1 === $site ? $primary : $secondary);
        });
        app()->instance(Sites::class, $sites);
        app()->setLocale('en-CA');

        $queuedJob = null;
        $queue = $this->getMockBuilder(FreeformQueueHandler::class)->setConstructorArgs([$settings])->onlyMethods(['push'])->getMock();
        $queue->expects($queued ? self::once() : self::never())->method('push')
            ->willReturnCallback(static function (ShouldQueue $job) use (&$queuedJob): void {
                $queuedJob = unserialize(serialize($job));
            })
        ;

        $queue->executeNotificationJob(new SendNotificationsJob([
            'formId' => 12,
            'submissionId' => $hasRecipients ? null : 42,
            'siteId' => $siteId,
            'recipients' => $hasRecipients ? RecipientCollection::fromArray([$address]) : null,
            'template' => new NotificationTemplate(),
        ]));
        if ($queued) {
            self::assertInstanceOf(SendNotificationsJob::class, $queuedJob);

            try {
                $queuedJob->handle();
                self::assertFalse($retryable, 'A retryable preparation failure must reach the queue.');
            } catch (RetryableNotificationPreparationException $exception) {
                self::assertTrue($retryable);
                self::assertSame('Notification variables could not be prepared', $exception->getMessage());
                self::assertNull($exception->getPrevious());
                self::assertSame(2, $queuedJob->tries);
                self::assertSame(0, $deliveries);

                $failPreparation = false;
                $queuedJob->handle();
            }
        }
        self::assertSame($recover ? ['email-error', 'email-sent'] : ['email-error'], $events);
        self::assertSame($recover ? 1 : 0, $deliveries);
        self::assertSame($primary, $current);
        self::assertSame('en-CA', app()->getLocale());
    }
}
