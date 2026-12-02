<?php

namespace Solspace\Freeform\Tests\Services;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Activity\ActivityContext;
use Solspace\Freeform\Library\Activity\ActivityDiagnostics;
use Solspace\Freeform\Library\DataObjects\NotificationTemplate;
use Solspace\Freeform\Library\Helpers\EditionHelper;
use Solspace\Freeform\Notifications\Components\Recipients\RecipientCollection;
use Solspace\Freeform\Records\Notifications\NotificationWrapperRecord;
use Solspace\Freeform\Records\Pro\Payments\PaymentRecord;
use Solspace\Freeform\Services\ActivityService;
use Solspace\Freeform\Services\MailerService;
use Solspace\Freeform\Services\Notifications\NotificationWrappersService;
use Twig\Environment;
use Twig\Error\Error as TwigError;
use Twig\Error\LoaderError;
use Twig\Error\RuntimeError;
use Twig\Error\SyntaxError;
use Twig\Loader\ArrayLoader;
use Twig\Sandbox\SecurityNotAllowedTagError;
use Twig\TwigFunction;

#[CoversClass(MailerService::class)]
class MailerTemplateErrorsTest extends TestCase
{
    private mixed $previousApp;
    private mixed $previousYiiApp;
    private MailerService $mailer;
    private Environment $twig;
    private NotificationWrappersService $wrappers;
    private ActivityService $activity;

    protected function setUp(): void
    {
        $this->previousApp = \Craft::$app;
        $this->previousYiiApp = \Yii::$app;
        $this->twig = new Environment(new ArrayLoader());
        $this->mailer = (new \ReflectionClass(MailerService::class))->newInstanceWithoutConstructor();
        $this->wrappers = $this->createStub(NotificationWrappersService::class);
        $this->activity = $this->createMock(ActivityService::class);
        $plugin = $this->getMockBuilder(Freeform::class)->disableOriginalConstructor()->onlyMethods(['get', '__get', 'edition', 'isPro'])->getMock();
        $plugin->method('isPro')->willReturn(true);
        $plugin->method('get')->willReturnMap([
            ['notificationWrappers', $this->wrappers],
            ['activity', $this->activity],
        ]);
        $plugin->method('__get')->with('notificationWrappers')->willReturn($this->wrappers);
        $edition = $this->createStub(EditionHelper::class);
        $edition->method('isBelow')->willReturn(true);
        $plugin->method('edition')->willReturn($edition);
        \Yii::$app = (object) ['loadedModules' => [Freeform::class => $plugin]];
        \Craft::$app = new class($this->twig) {
            public self $view;

            public function __construct(private Environment $twig)
            {
                $this->view = $this;
            }

            public function getTwig(): Environment
            {
                return $this->twig;
            }

            public function getProjectConfig(): self
            {
                return $this;
            }

            public function get(string $path): array
            {
                return [];
            }

            public function getSites(): self
            {
                return $this;
            }

            public function getCurrentSite(): object
            {
                return (object) ['uid' => 'qa'];
            }

            public function getTemplateMode(): string
            {
                return 'site';
            }

            public function setTemplateMode(string $mode): void {}
        };
    }

    protected function tearDown(): void
    {
        \Craft::$app = $this->previousApp;
        \Yii::$app = $this->previousYiiApp;
    }

    #[TestWith(['fromName', 'From Name'])]
    #[TestWith(['fromEmail', 'From Email'])]
    #[TestWith(['textBody', 'Plain-text body'])]
    #[TestWith(['body', 'HTML body'])]
    #[TestWith(['subject', 'Subject'])]
    #[TestWith(['cc', 'CC'])]
    #[TestWith(['bcc', 'BCC'])]
    #[TestWith(['replyToName', 'Reply-To Name'])]
    #[TestWith(['replyToEmail', 'Reply-To Email'])]
    #[TestWith(['presetAssets', 'Predefined Assets'])]
    public function testSyntaxErrorsIdentifyTheNotificationField(string $property, string $label): void
    {
        $notification = $this->notification();
        $notification->{$property} = "\n\n\n{% set address = person@example.com %}{{ address }}";

        try {
            $this->mailer->compileMessage($notification, []);
            self::fail('Expected a Twig syntax error');
        } catch (SyntaxError $exception) {
            self::assertStringContainsString('Unexpected character "@"', $exception->getMessage());
            self::assertStringContainsString('in "Notification: '.$label.'" at line 4 column ', $exception->getMessage());
            self::assertStringNotContainsString('__string_template__', $exception->getMessage());
            self::assertSame(4, $exception->getTemplateLine());
            self::assertGreaterThan(0, $exception->getTemplateColumn());
            self::assertSame(ActivityContext::MAIL_TEMPLATE_SYNTAX, ActivityContext::exceptionReason($exception, ActivityContext::MAIL_RENDER_FAILED));
            self::assertStringContainsString('Notification: '.$label, ActivityDiagnostics::fromException($exception)['message']);
        }
    }

    public function testWrapperErrorsIdentifyTheWrapper(): void
    {
        $notification = $this->notification();
        $notification->wrapperId = 1;
        $wrapper = $this->createStub(NotificationWrapperRecord::class);
        $wrapper->method('__get')->with('content')->willReturn('{% set address = person@example.com %}');
        $this->wrappers->method('getById')->with(1)->willReturn($wrapper);

        $this->expectException(SyntaxError::class);
        $this->expectExceptionMessage('in "Notification: Wrapper" at line 1');
        $this->mailer->compileMessage($notification, []);
    }

    public function testIncludedTemplateErrorsRetainTheirOwnNameAndLine(): void
    {
        $this->twig->getLoader()->setTemplate('footer.twig', "\n{% set address = person@example.com %}");
        $notification = $this->notification();
        $notification->body = '{% include "footer.twig" %}';

        $this->expectException(SyntaxError::class);
        $this->expectExceptionMessage('in "Notification: HTML body (footer.twig)" at line 2');
        $this->mailer->compileMessage($notification, [], trustedTemplate: true);
    }

    #[TestWith(['{{ missingValue }}', RuntimeError::class, ActivityContext::MAIL_RENDER_FAILED])]
    #[TestWith(['{% include "missing.twig" %}', LoaderError::class, ActivityContext::MAIL_TEMPLATE_UNAVAILABLE])]
    public function testOtherTwigFailuresRetainTheirTypeAndIdentifyTheField(string $body, string $exceptionClass, int $reason): void
    {
        $this->twig->enableStrictVariables();
        $notification = $this->notification();
        $notification->body = $body;

        try {
            $this->mailer->compileMessage($notification, [], trustedTemplate: true);
            self::fail('Expected a Twig error');
        } catch (TwigError $exception) {
            self::assertInstanceOf($exceptionClass, $exception);
            self::assertStringContainsString('Notification: HTML body', $exception->getMessage());
            self::assertSame($reason, ActivityContext::exceptionReason($exception, ActivityContext::MAIL_RENDER_FAILED));
        }
    }

    #[TestWith([123])]
    #[TestWith(['file-notification'])]
    public function testConfigurableTemplatesCannotUseCraftIncludes(int|string $id): void
    {
        $notification = $this->notification();
        $notification->id = $id;
        $notification->body = '{% include "footer.twig" %}';
        $this->twig->getLoader()->setTemplate('footer.twig', 'A normal site template');

        $this->expectException(SecurityNotAllowedTagError::class);
        $this->expectExceptionMessage('Notification: HTML body');
        $this->mailer->compileMessage($notification, []);
    }

    public function testConfigurableStringsCannotUseCraftTwigFunctions(): void
    {
        $this->twig->addFunction(new TwigFunction('previewMarker', static fn (): string => 'Preview only'));

        $this->expectException(SyntaxError::class);
        $this->expectExceptionMessage('Unknown "previewMarker" function');
        $this->mailer->renderString('{{ previewMarker() }}');
    }

    public function testConfigurableWrapperCannotUseCraftIncludes(): void
    {
        $notification = $this->notification();
        $notification->wrapperId = 1;
        $wrapper = $this->createStub(NotificationWrapperRecord::class);
        $wrapper->method('__get')->with('content')->willReturn('{% include "footer.twig" %}');
        $this->wrappers->method('getById')->with(1)->willReturn($wrapper);

        $this->expectException(SecurityNotAllowedTagError::class);
        $this->expectExceptionMessage('Notification: Wrapper');
        $this->mailer->compileMessage($notification, []);
    }

    public function testNotificationValuesAreRenderedAsData(): void
    {
        $notification = $this->notification();
        $notification->subject = '{{ value }}';
        $notification->body = '<p>{{ value }}</p>';

        $message = $this->mailer->compileMessage($notification, ['value' => '{{ 2 + 2 }}'])->getSymfonyEmail();
        self::assertSame('{{ 2 + 2 }}', $message->getSubject());
        self::assertSame('<p>{{ 2 + 2 }}</p>', $message->getHtmlBody());
    }

    public function testPaymentNotificationRendersRecordValues(): void
    {
        $notification = $this->notification();
        $notification->subject = '{{ payments[0].amount|number_format(2) }} {{ payments[0].currency }}';
        $payment = $this->createStub(PaymentRecord::class);
        $payment->method('getAttributes')->willReturn(['amount' => 42, 'currency' => 'CAD']);

        $message = $this->mailer->compileMessage($notification, ['payments' => [$payment]])->getSymfonyEmail();
        self::assertSame('42.00 CAD', $message->getSubject());
    }

    #[TestWith(['filename', 'PDF attachment filename'])]
    #[TestWith(['body', 'PDF attachment body'])]
    public function testPdfTemplateErrorsIdentifyTheAttachmentField(string $field, string $label): void
    {
        $invalid = '{% set address = person@example.com %}';
        $this->expectException(SyntaxError::class);
        $this->expectExceptionMessage('in "Notification: '.$label.'" at line 1');
        $this->mailer->renderPdf('body' === $field ? $invalid : 'Body', 'filename' === $field ? $invalid : 'Attachment', []);
    }

    public function testPlainEmailAddressesAndWrapperOutputRemainValid(): void
    {
        $notification = $this->notification();
        $notification->body = 'Contact: person@example.com';
        $notification->textBody = 'Contact: person@example.com';
        $notification->wrapperId = 1;
        $wrapper = $this->createStub(NotificationWrapperRecord::class);
        $wrapper->method('__get')->with('content')->willReturn('<main>{{ emailBody }}</main>');
        $this->wrappers->method('getById')->willReturn($wrapper);

        $message = $this->mailer->compileMessage($notification, []);
        self::assertSame('<main>Contact: person@example.com</main>', $message->getSymfonyEmail()->getHtmlBody());
        self::assertSame('Contact: person@example.com', $message->getSymfonyEmail()->getTextBody());
    }

    public function testAutoPlainTextIsGeneratedAfterWrapperFromRenderedHtml(): void
    {
        $notification = $this->notification();
        $notification->body = '<p>Hello <strong>world</strong></p>';
        $notification->textBody = 'should-not-render-when-auto';
        $notification->autoText = true;
        $notification->wrapperId = 1;
        $wrapper = $this->createStub(NotificationWrapperRecord::class);
        $wrapper->method('__get')->with('content')->willReturn('<div>Header</div>{{ emailBody }}<div>Footer</div>');
        $this->wrappers->method('getById')->willReturn($wrapper);

        $email = $this->mailer->compileMessage($notification, [])->getSymfonyEmail();
        self::assertSame('<div>Header</div><p>Hello <strong>world</strong></p><div>Footer</div>', $email->getHtmlBody());
        self::assertSame("Header\n\nHello world\n\nFooter", $email->getTextBody());
    }

    public function testExplicitPlainTextBodyIsKeptAsProvided(): void
    {
        $notification = $this->notification();
        $notification->body = '<p>HTML version</p>';
        $notification->textBody = 'Explicit plain text';
        $notification->autoText = false;

        $email = $this->mailer->compileMessage($notification, [])->getSymfonyEmail();
        self::assertSame('<p>HTML version</p>', $email->getHtmlBody());
        self::assertSame('Explicit plain text', $email->getTextBody());
    }

    public function testFormSpecificNotificationRendersLegacyFormToken(): void
    {
        $notification = $this->notification();
        $notification->formId = 7;
        $notification->subject = '{{ form }} ({{ form.handle }})';
        $notification->textBody = <<<'TWIG'
            Section: Technical Support
            Summary: {{ form }} from {{ firstName }} {{ lastName }}
            Details:
            {% for field in allFields %}{{ field.label }}: {{ field.valueAsString }}
            {% endfor %}
            Submitted: {{ submission.dateCreated.format('F j, Y H:i:s') }}
            TWIG;
        $notification->body = '<p>{{ form }} / {{ form.name }}</p>';

        $form = $this->createStub(Form::class);
        $form->method('getName')->willReturn('Help & Support');
        $form->method('getHandle')->willReturn('support');

        $firstName = $this->createStub(FieldInterface::class);
        $firstName->method('getLabel')->willReturn('First Name');
        $firstName->method('getValueAsString')->willReturn('Jane');
        $lastName = $this->createStub(FieldInterface::class);
        $lastName->method('getLabel')->willReturn('Last Name');
        $lastName->method('getValueAsString')->willReturn('Doe');

        $submission = $this->createStub(Submission::class);
        $submission->dateCreated = new \DateTime('2026-12-01 12:00:00 UTC');

        $email = $this->mailer->compileMessage($notification, [
            'form' => $form,
            'firstName' => $firstName,
            'lastName' => $lastName,
            'allFields' => [$firstName, $lastName],
            'submission' => $submission,
        ])->getSymfonyEmail();

        self::assertSame('Help & Support (support)', $email->getSubject());
        self::assertSame('<p>Help &amp; Support / Help &amp; Support</p>', $email->getHtmlBody());
        self::assertSame(<<<'TEXT'
            Section: Technical Support
            Summary: Help & Support from Jane Doe
            Details:
            First Name: Jane
            Last Name: Doe
            Submitted: December 1, 2026 12:00:00
            TEXT, $email->getTextBody());
    }

    public function testSendFailureRecordsTheFieldInCustomerDiagnostics(): void
    {
        $notification = $this->notification();
        $notification->textBody = '{% set address = person@example.com %}';
        $mailer = $this->getMockBuilder(MailerService::class)->disableOriginalConstructor()->onlyMethods(['processRecipients', 'compileTwigVariables'])->getMock();
        $mailer->method('processRecipients')->willReturn(['person@example.com']);
        $mailer->method('compileTwigVariables')->willReturn([]);
        $form = $this->createStub(Form::class);
        $form->method('getId')->willReturn(7);
        $this->activity->expects(self::once())->method('record')->with('email-error', 7, null, self::callback(static function ($metadata) {
            self::assertSame(ActivityContext::MAIL_TEMPLATE_SYNTAX, $metadata['reasonCode']);
            self::assertStringContainsString('Notification: Plain-text body', $metadata['diagnostics']['message']);
            self::assertStringNotContainsString('__string_template__', json_encode($metadata));
            self::assertStringNotContainsString('{% set', json_encode($metadata));

            return true;
        }));

        self::assertSame(0, $mailer->sendEmail($form, new RecipientCollection(), $notification));
    }

    private function notification(): NotificationTemplate
    {
        $notification = new NotificationTemplate();
        $notification->name = 'QA notification';
        $notification->handle = 'qa';
        $notification->fromName = 'Sender';
        $notification->fromEmail = 'sender@example.com';
        $notification->replyToEmail = 'reply@example.com';
        $notification->body = 'Body';
        $notification->textBody = 'Text';
        $notification->subject = 'Subject';
        $notification->includeAttachments = false;

        return $notification;
    }
}
