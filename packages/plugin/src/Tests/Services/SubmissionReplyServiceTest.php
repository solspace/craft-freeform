<?php

namespace Solspace\Freeform\Tests\Services;

use CraftCms\Cms\Site\Sites;
use Illuminate\Contracts\View\Factory;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Mail\Mailer;
use Illuminate\Mail\MailManager;
use Illuminate\Mail\SentMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Fields\Implementations\EmailField;
use Solspace\Freeform\Fields\Implementations\HiddenField;
use Solspace\Freeform\Fields\Implementations\TextField;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Collections\FieldCollection;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Mailing\CraftMessageAdapter;
use Solspace\Freeform\Library\Submissions\ReplyValidationException;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Records\SubmissionReplyRecord;
use Solspace\Freeform\Services\SubmissionReplyService;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Transport\NullTransport;

#[CoversClass(SubmissionReplyService::class)]
class SubmissionReplyServiceTest extends TestCase
{
    use UsesCraft6Container;

    private Mailer $mailer;
    private Submission $submission;
    private SubmissionReplyService $service;
    private Settings $settings;
    private Freeform $plugin;

    protected function setUp(): void
    {
        Schema::create(Submission::TABLE_STD, static function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('formId')->default(11);
            $table->boolean('replyDismissed')->default(false);
            $table->string('replyDismissedBy')->nullable();
            $table->integer('replyDismissedByUserId')->nullable();
            $table->dateTime('replyDismissedAt')->nullable();
            $table->boolean('hasPurgedReplies')->default(false);
        });
        Schema::create(SubmissionReplyRecord::TABLE, static function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('submissionId');
            $table->integer('sentByUserId')->nullable();
            $table->integer('attempt')->default(1);
            foreach (['authorName', 'recipient', 'cc', 'bcc', 'subject', 'body', 'status', 'sentByName', 'sentAt', 'requestKey', 'dateCreated', 'dateUpdated', 'uid'] as $column) {
                $table->text($column)->nullable();
            }
            $table->unique(['submissionId', 'requestKey']);
        });
        DB::table(Submission::TABLE_STD)->insert(['id' => 1]);

        $this->mailer = $this->createMock(Mailer::class);
        $manager = $this->createStub(MailManager::class);
        $manager->method('mailer')->willReturn($this->mailer);
        app()->instance('mail.manager', $manager);
        app('config')->set('mail.default', 'reply-test');
        app('config')->set('mail.mailers.reply-test.transport', 'smtp');

        $sites = $this->createStub(Sites::class);
        $sites->method('getEditableSiteIds')->willReturn(collect([1]));
        app()->instance(Sites::class, $sites);

        $this->plugin = $this->createStub(Freeform::class);
        $this->plugin->edition = Freeform::EDITION_PRO;
        $this->plugin->method('isPro')->willReturnCallback(fn () => Freeform::EDITION_PRO === $this->plugin->edition);
        app()->instance(Freeform::class, $this->plugin);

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

    public function testPlainTextMailableSendsLiteralReplyWithoutAView(): void
    {
        $mailer = new Mailer('reply-test', $this->createStub(Factory::class), new NullTransport());
        $mailer->alwaysFrom('support@example.test');
        $message = (new CraftMessageAdapter())
            ->setTo('customer@example.test')
            ->setSubject('Reply')
            ->setTextBody('Literal {{ template }} text.')
            ->toMailable()
        ;

        $sent = $mailer->send($message);
        self::assertInstanceOf(SentMessage::class, $sent);
        self::assertSame('Literal {{ template }} text.', $sent->getSymfonySentMessage()->getOriginalMessage()->getTextBody());
    }

    public function testRepeatSendReturnsTheStoredReplyWithoutAnotherDelivery(): void
    {
        $this->mailer->expects(self::once())->method('send')->willReturn($this->createStub(SentMessage::class));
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
        $this->mailer->expects(self::exactly(2))->method('send')->willReturnOnConsecutiveCalls(
            null,
            $this->createStub(SentMessage::class),
        );

        $reply = $this->send();
        self::assertSame(SubmissionReplyRecord::FAILED, $reply->status);
        self::assertSame(SubmissionReplyRecord::FAILED, $this->send()->status);
        self::assertNull($this->service->getLatestSent(1));
        $sent = $this->service->retry($this->submission, $reply->id, 1, 'Another staff member', 17);
        self::assertSame(SubmissionReplyRecord::SENT, $sent->status);
        self::assertSame('Another staff member', $sent->sentByName);
        self::assertSame(17, (int) $this->service->getLatestSent(1)->sentByUserId);
        self::assertSame(2, (int) $this->service->retry($this->submission, $reply->id, 1, 'Another staff member')->attempt);
    }

    public function testAnUnconfirmedOutcomeCannotBeRetried(): void
    {
        $this->mailer->expects(self::once())->method('send')->willThrowException(new TransportException('Delivery could not be confirmed'));
        $reply = $this->send();
        self::assertSame(SubmissionReplyRecord::UNKNOWN, $reply->status);
        self::assertSame(SubmissionReplyRecord::UNKNOWN, $this->service->retry($this->submission, $reply->id, 1, 'Staff member')->status);
        self::assertNull($this->service->getLatestSent(1));
    }

    public function testAnAddressOutsideTheSubmissionIsRejected(): void
    {
        $this->mailer->expects(self::never())->method('send');
        $this->expectException(ReplyValidationException::class);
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
        $this->mailer->expects(self::once())->method('send')->willReturn($this->createStub(SentMessage::class));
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
        $this->settings->allowEmailResponses = true;
        $this->settings->emailResponseWorkflow = Settings::EMAIL_RESPONSE_WORKFLOW_EXPECTED;

        $this->service->setReplyNeeded($this->submission, false, 'First administrator', 42);
        $dismissal = $this->service->getReplyDismissal($this->submission);
        self::assertSame('First administrator', $dismissal['author']);
        self::assertInstanceOf(\DateTimeImmutable::class, $dismissal['date']);
        self::assertNull($dismissal['authorUrl']);
        self::assertEquals(42, DB::table(Submission::TABLE_STD)->where('id', 1)->value('replyDismissedByUserId'));
        $this->service->setReplyNeeded($this->submission, false, 'Second administrator');
        self::assertEquals($dismissal, $this->service->getReplyDismissal($this->submission));
        self::assertSame('dismissed', $this->service->getReplyState($this->submission, false));
        self::assertSame('replied', $this->service->getReplyState($this->submission, true));
        self::assertEquals(1, DB::table(Submission::TABLE_STD)->where('id', 1)->value('replyDismissed'));

        $this->settings->emailResponseWorkflow = Settings::EMAIL_RESPONSE_WORKFLOW_TRACK_UNTIL_REPLIED;
        self::assertSame('pending', $this->service->getReplyState($this->submission, false));
        $this->settings->emailResponseWorkflow = Settings::EMAIL_RESPONSE_WORKFLOW_EXPECTED;
        self::assertSame('dismissed', $this->service->getReplyState($this->submission, false));

        $this->service->setReplyNeeded($this->submission, true);
        self::assertSame('pending', $this->service->getReplyState($this->submission, false));
        self::assertEquals(0, DB::table(Submission::TABLE_STD)->where('id', 1)->value('replyDismissed'));
        self::assertNull($this->service->getReplyDismissal($this->submission));
        self::assertNull(DB::table(Submission::TABLE_STD)->where('id', 1)->value('replyDismissedAt'));
        self::assertNull(DB::table(Submission::TABLE_STD)->where('id', 1)->value('replyDismissedByUserId'));
    }

    public function testResponseSummaryUsesFirstSuccessfulSendDate(): void
    {
        $failed = new SubmissionReplyRecord(['status' => SubmissionReplyRecord::FAILED]);
        $test = new SubmissionReplyRecord(['status' => SubmissionReplyRecord::TEST]);
        $firstSent = new SubmissionReplyRecord(['status' => SubmissionReplyRecord::SENT, 'sentAt' => '2026-12-01 15:00:00']);
        $laterRetry = new SubmissionReplyRecord(['status' => SubmissionReplyRecord::SENT, 'sentAt' => '2026-12-01 16:00:00']);

        self::assertSame(['sentCount' => 0, 'firstSentDate' => null, 'testCount' => 1, 'firstSentReply' => null], $this->service->getResponseSummary([$failed, $test]));

        $summary = $this->service->getResponseSummary([$firstSent, $test, $laterRetry, $failed]);
        self::assertSame(2, $summary['sentCount']);
        self::assertSame(1, $summary['testCount']);
        self::assertEquals($firstSent->getSentDate(), $summary['firstSentDate']);
        self::assertSame($firstSent, $summary['firstSentReply']);
    }

    public function testRetentionDeletesOnlyExpiredSentRepliesAndPreservesRepliedStatus(): void
    {
        DB::table(Submission::TABLE_STD)->insert([['id' => 2, 'formId' => 22], ['id' => 3, 'formId' => 11]]);

        $old = gmdate('Y-m-d H:i:s', time() - 31 * 86400);
        $recent = gmdate('Y-m-d H:i:s');

        // Old sent replies, a recent send created long ago, and an unsuccessful reply.
        DB::table(SubmissionReplyRecord::TABLE)->insert([
            ['id' => 1, 'submissionId' => 1, 'status' => SubmissionReplyRecord::SENT, 'sentAt' => $old, 'dateCreated' => $old, 'dateUpdated' => $recent],
            ['id' => 2, 'submissionId' => 2, 'status' => SubmissionReplyRecord::SENT, 'sentAt' => $old, 'dateCreated' => $old, 'dateUpdated' => $old],
            ['id' => 3, 'submissionId' => 2, 'status' => SubmissionReplyRecord::SENT, 'sentAt' => $recent, 'dateCreated' => $old, 'dateUpdated' => $recent],
            ['id' => 4, 'submissionId' => 3, 'status' => SubmissionReplyRecord::FAILED, 'sentAt' => null, 'dateCreated' => $old, 'dateUpdated' => $old],
            ['id' => 5, 'submissionId' => 3, 'status' => SubmissionReplyRecord::TEST, 'sentAt' => null, 'dateCreated' => $old, 'dateUpdated' => $old],
        ]);

        $this->service->purgeExpiredReplies();
        self::assertNotEmpty($this->service->getHistory(1));

        $this->settings->emailReplyRetentionDays = '30';
        $this->service->purgeExpiredReplies();
        $this->service->purgeExpiredReplies();

        self::assertSame([], $this->service->getHistory(1));
        self::assertCount(1, $this->service->getHistory(2));
        self::assertSame(3, (int) $this->service->getLatestSent(2)->id);
        self::assertCount(2, $this->service->getHistory(3));

        $replied = DB::table(Submission::TABLE_STD)
            ->where(['hasPurgedReplies' => true])
            ->orderBy('id')
            ->pluck('id')->all()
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
        $this->expectException(ReplyValidationException::class);
        $this->send(cc: 'private@example.test', bcc: 'PRIVATE@example.test');
    }

    public function testInvalidCopyAddressesAreRejectedBeforeSending(): void
    {
        $this->mailer->expects(self::never())->method('send');
        $this->expectException(ReplyValidationException::class);
        $this->send(bcc: 'not-an-address');
    }

    private function send(string $recipient = 'customer@example.test', string $cc = '', string $bcc = ''): SubmissionReplyRecord
    {
        return $this->service->send($this->submission, 'Staff member', str_repeat('a', 32), $recipient, 'Subject', "Literal {{ template }} text.\n", cc: $cc, bcc: $bcc);
    }
}
