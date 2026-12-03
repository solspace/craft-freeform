<?php

namespace Solspace\Freeform\Tests\Services;

use craft\config\GeneralConfig;
use craft\db\Query;
use craft\mail\Mailer;
use craft\mail\Message;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Fields\Implementations\EmailField;
use Solspace\Freeform\Fields\Implementations\HiddenField;
use Solspace\Freeform\Fields\Implementations\TextField;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Collections\FieldCollection;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Submissions\ReplyValidationException;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Records\SubmissionReplyRecord;
use Solspace\Freeform\Services\SubmissionReplyService;
use yii\db\Connection;
use yii\mail\MailEvent;
use yii\web\BadRequestHttpException;

#[CoversClass(SubmissionReplyService::class)]
class SubmissionReplyServiceTest extends TestCase
{
    private mixed $previousApp;
    private mixed $previousYiiApp;
    private Connection $db;
    private Mailer $mailer;
    private Submission $submission;
    private SubmissionReplyService $service;
    private Settings $settings;
    private Freeform $plugin;

    protected function setUp(): void
    {
        $this->previousApp = \Craft::$app;
        $this->previousYiiApp = \Yii::$app;
        $this->db = new Connection(['dsn' => 'sqlite::memory:', 'schemaCache' => null]);
        $this->db->createCommand()->createTable(SubmissionReplyRecord::tableName(), [
            'id' => 'integer PRIMARY KEY',
            'submissionId' => 'integer NOT NULL',
            'authorName' => 'text',
            'recipient' => 'text',
            'cc' => 'text',
            'bcc' => 'text',
            'subject' => 'text',
            'body' => 'text',
            'status' => 'text',
            'sentByName' => 'text',
            'sentByUserId' => 'integer',
            'sentAt' => 'text',
            'requestKey' => 'text',
            'attempt' => 'integer',
            'dateCreated' => 'text',
            'dateUpdated' => 'text',
            'uid' => 'text',
            'UNIQUE (submissionId, requestKey)',
        ])->execute();

        $this->mailer = $this->getMockBuilder(Mailer::class)->onlyMethods(['compose', 'send'])->getMock();
        $message = $this->createMock(Message::class);
        $message->method('setTo')->willReturnSelf();
        $message->method('setCc')->willReturnSelf();
        $message->method('setBcc')->willReturnSelf();
        $message->method('setSubject')->willReturnSelf();
        $message->method('setTextBody')->willReturnSelf();
        $this->mailer->method('compose')->willReturn($message);
        \Craft::$app = \Yii::$app = new class($this->db, $this->mailer) {
            public array $loadedModules = [];

            public function __construct(public Connection $db, private Mailer $mailer) {}

            public function getDb(): Connection
            {
                return $this->db;
            }

            public function getMailer(): Mailer
            {
                return $this->mailer;
            }

            public function getSites(): object
            {
                return new class {
                    public function getEditableSiteIds(): array
                    {
                        return [1];
                    }
                };
            }

            public function getUser(): object
            {
                return new class {
                    public function getIsAdmin(): bool
                    {
                        return false;
                    }
                };
            }

            public function getConfig(): object
            {
                return new class {
                    public function getLoadingConfigFile(): ?string
                    {
                        return null;
                    }

                    public function getGeneral(): GeneralConfig
                    {
                        return new GeneralConfig();
                    }
                };
            }
        };

        $this->plugin = (new \ReflectionClass(Freeform::class))->newInstanceWithoutConstructor();
        $this->plugin->edition = Freeform::EDITION_PRO;
        Freeform::setInstance($this->plugin);

        $field = $this->createMock(EmailField::class);
        $field->method('getValue')->willReturn('customer@example.test');
        $field->method('getLabel')->willReturn('Customer email');
        $this->submission = $this->createMock(Submission::class);
        $this->submission->id = 1;
        $this->submission->siteId = 1;
        $this->submission->method('getIsEditable')->willReturn(true);
        $this->submission->method('getFieldCollection')->willReturn(new FieldCollection([$field]));
        $this->settings = $this->getMockBuilder(Settings::class)->disableOriginalConstructor()->onlyMethods([])->getMock();
        $this->service = new SubmissionReplyService($this->settings);
    }

    protected function tearDown(): void
    {
        $this->db->close();
        \Craft::$app = $this->previousApp;
        \Yii::$app = $this->previousYiiApp;
    }

    public function testRepeatSendReturnsTheStoredReplyWithoutAnotherDelivery(): void
    {
        $this->mailer->expects(self::once())->method('send')->willReturn(true);
        $reply = $this->send();
        $repeat = $this->send();

        self::assertSame(SubmissionReplyRecord::SENT, $repeat->status);
        self::assertSame($reply->id, $repeat->id);
        self::assertSame('Staff member', $repeat->authorName);
        self::assertSame('Staff member', $this->service->getLatestSent(1)->sentByName);
        self::assertNotNull($reply->getSentDate());
        self::assertSame("Literal {{ template }} text.\n", $repeat->body);
        self::assertCount(1, $this->service->getHistory(1));
    }

    public function testOnlyAnExplicitRetryOfTheCurrentFailedAttemptCanSendAgain(): void
    {
        $cancel = static function (MailEvent $event): void {
            $event->isValid = false;
        };
        $this->mailer->on(Mailer::EVENT_BEFORE_SEND, $cancel);
        $this->mailer->expects(self::exactly(2))->method('send')->willReturnCallback(function (Message $message): bool {
            $this->mailer->trigger(Mailer::EVENT_BEFORE_SEND, $event = new MailEvent(['message' => $message]));

            return $event->isValid;
        });

        $reply = $this->send();
        self::assertSame(SubmissionReplyRecord::FAILED, $reply->status);
        self::assertSame(SubmissionReplyRecord::FAILED, $this->send()->status);
        $this->mailer->off(Mailer::EVENT_BEFORE_SEND, $cancel);
        self::assertNull($this->service->getLatestSent(1));
        $sent = $this->service->retry($this->submission, $reply->id, 1, 'Another staff member', 17);
        self::assertSame(SubmissionReplyRecord::SENT, $sent->status);
        self::assertSame('Another staff member', $sent->sentByName);
        self::assertSame(17, (int) $this->service->getLatestSent(1)->sentByUserId);
        self::assertSame(2, (int) $this->service->retry($this->submission, $reply->id, 1, 'Another staff member')->attempt);
    }

    public function testAnUnconfirmedOutcomeCannotBeRetried(): void
    {
        $this->mailer->expects(self::once())->method('send')->willReturn(false);
        $reply = $this->send();
        self::assertSame(SubmissionReplyRecord::UNKNOWN, $reply->status);
        self::assertSame(SubmissionReplyRecord::UNKNOWN, $this->service->retry($this->submission, $reply->id, 1, 'Staff member')->status);
        self::assertNull($this->service->getLatestSent(1));
    }

    public function testAnAddressOutsideTheSubmissionIsRejected(): void
    {
        $this->mailer->expects(self::never())->method('send');
        $this->expectException(BadRequestHttpException::class);
        $this->send('unrelated@example.test');
    }

    public function testReplyPermissionAndAccessToTheSubmissionAreCheckedIndependently(): void
    {
        $this->settings->allowEmailResponses = true;
        $access = strtolower(Freeform::PERMISSION_SUBMISSIONS_ACCESS);
        $reply = strtolower(Freeform::PERMISSION_SUBMISSIONS_REPLY);
        PermissionHelper::asAuthenticatedUser(function (): void {
            self::assertTrue($this->service->canView($this->submission));
            self::assertFalse($this->service->canSend());
        }, [$access]);
        PermissionHelper::asAuthenticatedUser(function (): void {
            self::assertTrue($this->service->canSend());
            self::assertFalse($this->service->canView($this->submission));
        }, [$reply]);

        $this->submission->siteId = 2;
        PermissionHelper::asAuthenticatedUser(function (): void {
            self::assertFalse($this->service->canView($this->submission));
        }, [$access, $reply]);
    }

    public function testCopyAddressesAreSavedWithTheReply(): void
    {
        $this->mailer->expects(self::once())->method('send')->willReturn(true);
        $reply = $this->send(cc: 'first@example.test, second@example.test; FIRST@example.test', bcc: 'private@example.test');
        self::assertSame(['first@example.test', 'second@example.test'], $reply->getCcAddresses());
        self::assertSame(['private@example.test'], $this->service->getHistory(1)[0]->getBccAddresses());
    }

    public function testInsertableValuesExcludeEmptyHiddenAndEncryptedFields(): void
    {
        $submission = $this->createMock(Submission::class);
        $visible = $this->createMock(TextField::class);
        $visible->method('getHandle')->willReturn('subject');
        $visible->method('getLabel')->willReturn('Question');
        $visible->method('getValueAsString')->willReturn('Plan <A> and {{ 2 + 2 }}');
        $empty = $this->createMock(TextField::class);
        $empty->method('getHandle')->willReturn('empty');
        $empty->method('getValueAsString')->willReturn(' ');
        $hidden = $this->createMock(HiddenField::class);
        $hidden->method('getHandle')->willReturn('hidden');
        $hidden->expects(self::never())->method('getValueAsString');
        $encrypted = $this->createMock(TextField::class);
        $encrypted->method('getHandle')->willReturn('private');
        $encrypted->method('isEncrypted')->willReturn(true);
        $encrypted->expects(self::never())->method('getValueAsString');
        $submission->method('getFieldCollection')->willReturn(new FieldCollection([$visible, $empty, $hidden, $encrypted]));

        self::assertSame([
            ['handle' => 'subject', 'label' => 'Question', 'value' => 'Plan <A> and {{ 2 + 2 }}'],
        ], $this->service->getInsertableValues($submission));
    }

    public function testEmailResponsesRequireOptIn(): void
    {
        PermissionHelper::asAuthenticatedUser(function (): void {
            self::assertFalse($this->service->canSend());
            self::assertFalse($this->service->expectsReplies());
            $this->settings->allowEmailResponses = true;
            self::assertTrue($this->service->canSend());
            self::assertFalse($this->service->expectsReplies());

            $this->settings->emailResponseWorkflow = Settings::EMAIL_RESPONSE_WORKFLOW_EXPECTED;
            self::assertTrue($this->service->expectsReplies());
            self::assertTrue($this->service->allowsReplyDismissal());
            self::assertTrue($this->service->canSend());

            $this->settings->emailResponseWorkflow = Settings::EMAIL_RESPONSE_WORKFLOW_TRACK_UNTIL_REPLIED;
            self::assertTrue($this->service->expectsReplies());
            self::assertFalse($this->service->allowsReplyDismissal());

            $this->settings->allowEmailResponses = false;
            self::assertFalse($this->service->expectsReplies());
        }, [strtolower(Freeform::PERMISSION_SUBMISSIONS_REPLY)]);
    }

    public function testReplyPermissionsAndTrackingRequirePro(): void
    {
        $this->settings->allowEmailResponses = true;
        $this->settings->emailResponseWorkflow = Settings::EMAIL_RESPONSE_WORKFLOW_EXPECTED;
        $this->submission->replyDismissed = true;

        PermissionHelper::asAuthenticatedUser(function (): void {
            foreach ([Freeform::EDITION_EXPRESS, Freeform::EDITION_LITE] as $edition) {
                $this->plugin->edition = $edition;
                self::assertFalse($this->service->canView($this->submission));
                self::assertFalse($this->service->canSend());
                self::assertFalse($this->service->expectsReplies());
                self::assertFalse($this->service->allowsReplyDismissal());
                self::assertFalse($this->service->isReplyDismissed($this->submission));
            }

            $this->plugin->edition = Freeform::EDITION_PRO;
            self::assertTrue($this->service->canView($this->submission));
            self::assertTrue($this->service->canSend());
            self::assertTrue($this->service->isReplyDismissed($this->submission));
        }, [strtolower(Freeform::PERMISSION_SUBMISSIONS_ACCESS), strtolower(Freeform::PERMISSION_SUBMISSIONS_REPLY)]);
    }

    public function testReplyDismissalIsPersistedAndOnlyAppliesToTheExpectedWorkflow(): void
    {
        $this->db->createCommand()->createTable(Submission::TABLE, [
            'id' => 'integer PRIMARY KEY',
            'replyDismissed' => 'boolean NOT NULL DEFAULT FALSE',
        ])->execute();
        $this->db->createCommand()->insert(Submission::TABLE, ['id' => $this->submission->id])->execute();
        $this->settings->allowEmailResponses = true;
        $this->settings->emailResponseWorkflow = Settings::EMAIL_RESPONSE_WORKFLOW_EXPECTED;

        $this->service->setReplyNeeded($this->submission, false);
        $this->service->setReplyNeeded($this->submission, false);
        self::assertSame('dismissed', $this->service->getReplyState($this->submission, false));
        self::assertSame('replied', $this->service->getReplyState($this->submission, true));
        self::assertEquals(1, $this->db->createCommand('SELECT [[replyDismissed]] FROM '.Submission::TABLE)->queryScalar());

        $this->settings->emailResponseWorkflow = Settings::EMAIL_RESPONSE_WORKFLOW_TRACK_UNTIL_REPLIED;
        self::assertSame('pending', $this->service->getReplyState($this->submission, false));
        $this->settings->emailResponseWorkflow = Settings::EMAIL_RESPONSE_WORKFLOW_EXPECTED;
        self::assertSame('dismissed', $this->service->getReplyState($this->submission, false));

        $this->service->setReplyNeeded($this->submission, true);
        self::assertSame('pending', $this->service->getReplyState($this->submission, false));
        self::assertEquals(0, $this->db->createCommand('SELECT [[replyDismissed]] FROM '.Submission::TABLE)->queryScalar());
    }

    public function testResponseSummaryUsesFirstSuccessfulSendDate(): void
    {
        $failed = new SubmissionReplyRecord(['status' => SubmissionReplyRecord::FAILED]);
        $test = new SubmissionReplyRecord(['status' => SubmissionReplyRecord::TEST]);
        $firstSent = new SubmissionReplyRecord(['status' => SubmissionReplyRecord::SENT, 'sentAt' => '2026-12-01 15:00:00']);
        $laterRetry = new SubmissionReplyRecord(['status' => SubmissionReplyRecord::SENT, 'sentAt' => '2026-12-01 16:00:00']);

        self::assertSame(['sentCount' => 0, 'firstSentDate' => null], $this->service->getResponseSummary([$failed, $test]));

        $summary = $this->service->getResponseSummary([$firstSent, $test, $laterRetry, $failed]);
        self::assertSame(2, $summary['sentCount']);
        self::assertEquals($firstSent->getSentDate(), $summary['firstSentDate']);
    }

    public function testRetentionDeletesOnlyExpiredSentRepliesAndPreservesRepliedStatus(): void
    {
        $this->db->createCommand()->createTable(Submission::TABLE, [
            'id' => 'integer PRIMARY KEY',
            'formId' => 'integer NOT NULL',
            'hasPurgedReplies' => 'boolean NOT NULL DEFAULT FALSE',
        ])->execute();
        $this->db->createCommand()->batchInsert(Submission::TABLE, ['id', 'formId'], [[1, 11], [2, 22], [3, 11]])->execute();

        $old = gmdate('Y-m-d H:i:s', time() - 31 * 86400);
        $recent = gmdate('Y-m-d H:i:s');

        // Old sent replies, a recent send created long ago, and an unsuccessful reply.
        $this->db->createCommand()->batchInsert(SubmissionReplyRecord::tableName(), [
            'id', 'submissionId', 'status', 'sentAt', 'dateCreated', 'dateUpdated',
        ], [
            [1, 1, SubmissionReplyRecord::SENT, $old, $old, $recent],
            [2, 2, SubmissionReplyRecord::SENT, $old, $old, $old],
            [3, 2, SubmissionReplyRecord::SENT, $recent, $old, $recent],
            [4, 3, SubmissionReplyRecord::FAILED, null, $old, $old],
            [5, 3, SubmissionReplyRecord::TEST, null, $old, $old],
        ])->execute();

        $this->service->purgeExpiredReplies();
        self::assertNotEmpty($this->service->getHistory(1));

        $this->settings->emailReplyRetentionDays = '30';
        $this->service->purgeExpiredReplies();
        $this->service->purgeExpiredReplies();

        self::assertSame([], $this->service->getHistory(1));
        self::assertCount(1, $this->service->getHistory(2));
        self::assertSame(3, (int) $this->service->getLatestSent(2)->id);
        self::assertCount(2, $this->service->getHistory(3));

        $replied = (new Query())
            ->select('id')
            ->from(Submission::TABLE)
            ->where(['hasPurgedReplies' => true])
            ->orderBy('id')
            ->column()
        ;
        $replied = array_map('intval', $replied);
        self::assertSame([1, 2], $replied);
        $this->submission->hasPurgedReplies = \in_array($this->submission->id, $replied, true);
        self::assertSame('replied', $this->service->getReplyState($this->submission, false));

        self::assertSame(0, $this->service->countSentReplies(11));
        self::assertSame(1, $this->service->countSentReplies(22));
        self::assertSame(0, $this->service->purgeReplies(null, 11));
        self::assertSame(1, $this->service->purgeReplies(null, 22));
        self::assertSame([], $this->service->getHistory(2));
        self::assertCount(2, $this->service->getHistory(3));
    }

    public function testBlankSubjectHasASubjectError(): void
    {
        $this->mailer->expects(self::never())->method('send');

        try {
            $this->service->send($this->submission, 'Staff member', str_repeat('a', 32), 'customer@example.test', '  ', 'Draft response.');
            self::fail('Expected a subject error.');
        } catch (ReplyValidationException $exception) {
            self::assertSame('subject', $exception->field);
            self::assertSame('Enter a subject.', $exception->getMessage());
        }
    }

    public function testARecipientCannotBeBothCopiedAndBlindCopied(): void
    {
        $this->mailer->expects(self::never())->method('send');
        $this->expectException(BadRequestHttpException::class);
        $this->send(cc: 'private@example.test', bcc: 'PRIVATE@example.test');
    }

    public function testInvalidCopyAddressesAreRejectedBeforeSending(): void
    {
        $this->mailer->expects(self::never())->method('send');
        $this->expectException(BadRequestHttpException::class);
        $this->send(bcc: 'not-an-address');
    }

    private function send(string $recipient = 'customer@example.test', string $cc = '', string $bcc = ''): SubmissionReplyRecord
    {
        return $this->service->send($this->submission, 'Staff member', str_repeat('a', 32), $recipient, 'Subject', "Literal {{ template }} text.\n", cc: $cc, bcc: $bcc);
    }
}
