<?php

namespace Solspace\Freeform\Tests\Services;

use craft\config\GeneralConfig;
use craft\elements\Asset;
use craft\mail\Message;
use craft\services\Assets;
use craft\web\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Notifications\Parsers\HtmlTemplateParser;
use Solspace\Freeform\Bundles\Rules\RuleValidator;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\Mailer\RenderEmailEvent;
use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Fields\Implementations\FileUploadField;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Form\Layout\FormLayout;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Activity\ActivityContext;
use Solspace\Freeform\Library\Activity\ActivityDiagnostics;
use Solspace\Freeform\Library\Collections\FieldCollection;
use Solspace\Freeform\Library\DataObjects\NotificationTemplate;
use Solspace\Freeform\Library\Helpers\EditionHelper;
use Solspace\Freeform\Notifications\Components\Recipients\RecipientCollection;
use Solspace\Freeform\Records\Notifications\NotificationWrapperRecord;
use Solspace\Freeform\Services\ActivityService;
use Solspace\Freeform\Services\MailerService;
use Solspace\Freeform\Services\Notifications\NotificationWrappersService;
use Solspace\Freeform\Services\SettingsService;
use Twig\Environment;
use Twig\Error\Error as TwigError;
use Twig\Error\LoaderError;
use Twig\Error\RuntimeError;
use Twig\Error\SyntaxError;
use Twig\Loader\ArrayLoader;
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
    private EditionHelper $edition;
    private SettingsService $settings;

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
        $this->settings = $this->createStub(SettingsService::class);
        $plugin->method('__get')->willReturnMap([
            ['notificationWrappers', $this->wrappers],
            ['settings', $this->settings],
        ]);
        $this->edition = $this->createStub(EditionHelper::class);
        $plugin->method('edition')->willReturn($this->edition);
        \Yii::$app = (object) ['loadedModules' => [Freeform::class => $plugin], 'charset' => 'UTF-8'];
        \Craft::$app = new class($this->twig) {
            public self $view;
            public Assets $assets;
            public Request $request;
            public object $mailer;
            public string $templateMode = 'cp';
            public array $mailSettings = [];

            public function __construct(private Environment $twig)
            {
                $this->view = $this;
            }

            public function getTwig(): Environment
            {
                return $this->twig;
            }

            public function getAssets(): Assets
            {
                return $this->assets;
            }

            public function getConfig(): self
            {
                return $this;
            }

            public function getGeneral(): GeneralConfig
            {
                return new GeneralConfig(['baseCpUrl' => 'https://cp.example.com', 'omitScriptNameInUrls' => true]);
            }

            public function getLoadingConfigFile(): ?string
            {
                return null;
            }

            public function getRequest(): Request
            {
                return $this->request;
            }

            public function getIsInitialized(): bool
            {
                return false;
            }

            public function getProjectConfig(): self
            {
                return $this;
            }

            public function get(string $path): array
            {
                return 'email' === $path ? $this->mailSettings : [];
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
                return $this->templateMode;
            }

            public function setTemplateMode(string $mode): void
            {
                $this->templateMode = $mode;
            }
        };
    }

    protected function tearDown(): void
    {
        \Craft::$app = $this->previousApp;
        \Yii::$app = $this->previousYiiApp;
    }

    #[TestWith([null, false])]
    #[TestWith([1, false])]
    #[TestWith([1, true])]
    #[TestWith([null, true, true])]
    public function testUploadLinksRenderInHtmlAndPlainText(?int $formId, bool $saved, bool $fileTemplate = false): void
    {
        $field = $this->createStub(FileUploadField::class);
        $field->method('getId')->willReturn(8);
        $field->method('getHandle')->willReturn('documents');
        $field->method('getLabel')->willReturn('Files & photos');
        $field->method('getValue')->willReturn([1, 2, 3]);
        $hiddenField = $this->createStub(FileUploadField::class);
        $hiddenField->method('getValue')->willReturn([4]);
        $public = $this->createStub(Asset::class);
        $public->method('getFilename')->willReturn('photo & scan.jpg');
        $public->method('getUrl')->willReturn('https://example.com/uploads/photo.jpg?a=1&b=2');
        $private = $this->createStub(Asset::class);
        $private->id = 2;
        $private->method('getFilename')->willReturn('private.pdf');
        $private->method('getUrl')->willReturn(null);

        $assets = $this->createMock(Assets::class);
        $assets->expects(self::exactly(3))->method('getAssetById')->willReturnMap([[1, null, $public], [2, null, $private], [3, null, null]]);
        \Craft::$app->assets = $assets;
        $rules = $this->createStub(RuleValidator::class);
        $rules->method('isFieldHidden')->willReturnCallback(static fn ($form, $candidate) => $candidate === $hiddenField);
        $form = $this->createStub(Form::class);
        $field->method('getForm')->willReturn($form);
        $form->method('getSiteHandle')->willReturn('qa');
        $uploadsField = $this->createStub(FieldInterface::class);
        $uploadsField->method('getHandle')->willReturn('uploads');
        $uploadsField->method('getValueAsString')->willReturn('existing upload value');
        $uploadLinksField = $this->createStub(FieldInterface::class);
        $uploadLinksField->method('getHandle')->willReturn('uploadLinks');
        $uploadLinksField->method('getValueAsString')->willReturn('existing link value');
        $layout = $this->createStub(FormLayout::class);
        $layout->method('getFields')->willReturn(new FieldCollection([$field, $hiddenField, $uploadsField, $uploadLinksField]));
        $form->method('getLayout')->willReturn($layout);
        $mailer = new MailerService([], $rules);
        $mailer->on(MailerService::EVENT_BEFORE_RENDER, static function (RenderEmailEvent $event): void {
            $loops = $event->getTwigVariable('loops');
            $loops['fields']['all'] = 'existing field loop';
            $event->setTwigVariable('loops', $loops);
        });
        $parser = new HtmlTemplateParser();
        $token = $parser->fromTwig('<p>{{ loops.uploadLinks }}</p>');
        self::assertStringContainsString('data-freeform-token="loops.uploadLinks">Uploaded File Links</span>', $token);
        $body = $parser->toTwig($token).'{{ uploads.valueAsString }} / {{ uploadLinks.valueAsString }} / {{ loops.fields.all }}';
        $textBody = '{{ loops.uploadLinks }}';
        $notification = $this->notification();
        if ($fileTemplate) {
            $path = tempnam(sys_get_temp_dir(), 'freeform-notification-');

            try {
                file_put_contents($path, "{# templateName: Upload Links #}\n{# subject: Upload Links #}\n{# fromEmail: sender@example.com #}\n{# fromName: Sender #}\n".$body."\n{# text #}\n".$textBody."\n{# /text #}\n");
                $notification = NotificationTemplate::fromFile($path);
            } finally {
                unlink($path);
            }
        } else {
            $notification->formId = $formId;
            $notification->body = $body;
            $notification->textBody = $textBody;
        }

        $submission = null;
        $privateUrl = null;
        if ($saved) {
            \Craft::$app->request = $this->createStub(Request::class);
            $submission = $this->createStub(Submission::class);
            $submission->id = 5;
            $privateUrl = 'https://cp.example.com/admin/freeform/submissions/5/uploads/8/2?site=qa';
        }
        $variables = $mailer->compileTwigVariables($form, $notification, $submission);
        self::assertSame([$uploadsField, $uploadLinksField], $variables['allFields']);
        self::assertSame($uploadsField, $variables['uploads']);
        self::assertSame($uploadLinksField, $variables['uploadLinks']);
        self::assertSame([
            ['filename' => 'photo & scan.jpg', 'url' => 'https://example.com/uploads/photo.jpg?a=1&b=2', 'downloadUrl' => 'https://example.com/uploads/photo.jpg?a=1&b=2'],
            ['filename' => 'private.pdf', 'url' => null, 'downloadUrl' => $privateUrl],
        ], $variables['loops']['uploads']['documents']['files']);

        $email = $mailer->compileMessage($notification, $variables)->getSymfonyEmail();
        $privateHtml = $privateUrl ? '<a href="'.$privateUrl.'">private.pdf</a>' : 'private.pdf';
        $privateText = $privateUrl ? 'private.pdf: '.$privateUrl : 'private.pdf';
        self::assertSame('<p><strong>Files &amp; photos</strong><br><a href="https://example.com/uploads/photo.jpg?a=1&amp;b=2">photo &amp; scan.jpg</a><br>'.$privateHtml.'</p>existing upload value / existing link value / existing field loop', trim($email->getHtmlBody()));
        self::assertSame("Files & photos\nphoto & scan.jpg: https://example.com/uploads/photo.jpg?a=1&b=2\n".$privateText, trim($email->getTextBody()));

        $notification->body = '{% for file in loops.uploads.documents.files ?? [] %}{{ file.filename }};{% endfor %}';
        $custom = $mailer->compileMessage($notification, $variables)->getSymfonyEmail();
        self::assertSame('photo &amp; scan.jpg;private.pdf;', $custom->getHtmlBody());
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
        $this->mailer->compileMessage($notification, []);
    }

    #[TestWith(['{{ missingValue }}', RuntimeError::class, ActivityContext::MAIL_RENDER_FAILED])]
    #[TestWith(['{% include "missing.twig" %}', LoaderError::class, ActivityContext::MAIL_TEMPLATE_UNAVAILABLE])]
    public function testOtherTwigFailuresRetainTheirTypeAndIdentifyTheField(string $body, string $exceptionClass, int $reason): void
    {
        $this->twig->enableStrictVariables();
        $notification = $this->notification();
        $notification->body = $body;

        try {
            $this->mailer->compileMessage($notification, []);
            self::fail('Expected a Twig error');
        } catch (TwigError $exception) {
            self::assertInstanceOf($exceptionClass, $exception);
            self::assertStringContainsString('Notification: HTML body', $exception->getMessage());
            self::assertSame($reason, ActivityContext::exceptionReason($exception, ActivityContext::MAIL_RENDER_FAILED));
        }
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

    #[TestWith(['{{ general.systemName }} Test', 'Craft Sender Test', false])]
    #[TestWith(['QA · {{ general.systemName }}', 'QA · Site Sender', true])]
    #[TestWith(['QA · {{ general.systemName }} Test', 'QA · Site Sender Test', true])]
    #[TestWith(['QA · {{ general.systemName }} ${SENDER_SUFFIX}', 'QA · Craft Sender ${SENDER_SUFFIX}', false])]
    #[TestWith(['{{ craft.app.projectConfig.get("email.fromName") }}', 'Site Sender', true])]
    public function testRestrictedSenderNameCanWrapCraftDefaultInLiteralText(string $source, string $expected, bool $siteOverride): void
    {
        \Craft::$app->mailSettings = ['fromName' => 'Craft Sender'];
        if ($siteOverride) {
            \Craft::$app->mailSettings['siteOverrides'] = ['qa' => ['fromName' => 'Site Sender']];
        }

        $notification = $this->notification();
        $notification->fromName = $source;
        $notification->restrictTwig();

        $email = $this->mailer->compileMessage($notification, [])->getSymfonyEmail();
        self::assertSame($expected, $email->getFrom()[0]->getName());
    }

    #[TestWith(['subject', 'Subject'])]
    #[TestWith(['fromEmail', 'From Email'])]
    #[TestWith(['fromName', 'From Name'])]
    #[TestWith(['cc', 'CC'])]
    #[TestWith(['bcc', 'BCC'])]
    #[TestWith(['replyToEmail', 'Reply-To Email'])]
    #[TestWith(['body', 'HTML body'])]
    #[TestWith(['textBody', 'Plain-text body'])]
    public function testRestrictedSharedNotificationChecksEveryTwigField(string $property, string $field): void
    {
        $notification = $this->notification();
        $notification->{$property} = '{{ qa_address() }}';
        $this->twig->addFunction(new TwigFunction('qa_address', static fn (): string => 'qa@example.test'));

        $this->mailer->compileMessage($notification, []);

        $notification->restrictTwig();

        try {
            $this->mailer->compileMessage($notification, []);
            self::fail('Restricted template rendered an advanced Twig function.');
        } catch (SyntaxError $error) {
            self::assertStringContainsString('qa_address', $error->getRawMessage());
            self::assertSame('Notification: '.$field, $error->getSourceContext()->getName());
        }
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function testWrapperUsesItsOwnTwigMode(bool $allowAdvancedTwig): void
    {
        $notification = $this->notification();
        $notification->wrapperId = 1;
        $wrapper = $this->createStub(NotificationWrapperRecord::class);
        $wrapper->method('getAttribute')->with('allowAdvancedTwig')->willReturn($allowAdvancedTwig);
        $wrapper->method('__get')->with('content')->willReturn('<main>{{ emailBody }}: {{ qa_footer() }}</main>');
        $this->wrappers->method('getById')->willReturn($wrapper);
        $this->twig->addFunction(new TwigFunction('qa_footer', static fn (): string => 'Footer'));

        if ($allowAdvancedTwig) {
            $notification->restrictTwig();
            self::assertSame('<main>Body: Footer</main>', $this->mailer->compileMessage($notification, [])->getSymfonyEmail()->getHtmlBody());

            return;
        }

        $this->expectException(SyntaxError::class);
        $this->mailer->compileMessage($notification, []);
    }

    #[TestWith(['{% set address = person@example.com %}', null, ActivityContext::MAIL_TEMPLATE_SYNTAX])]
    #[TestWith(['{% include "private-template.twig" %}', null, ActivityContext::MAIL_TEMPLATE_UNAVAILABLE])]
    #[TestWith(['{% include "private-template.twig" %}', 9, ActivityContext::MAIL_SANDBOX_DENIED])]
    public function testSendFailureRecordsSafeTemplateLocation(string $body, ?int $templateFormId, int $reason): void
    {
        $notification = $this->notification();
        $notification->textBody = $body;
        $notification->formId = $templateFormId;
        $mailer = $this->getMockBuilder(MailerService::class)->disableOriginalConstructor()->onlyMethods(['processRecipients', 'compileTwigVariables'])->getMock();
        $mailer->method('processRecipients')->willReturn(['person@example.com']);
        $mailer->method('compileTwigVariables')->willReturn([]);
        $form = $this->createStub(Form::class);
        $form->method('getId')->willReturn(7);
        $this->activity->expects(self::once())->method('record')->with('email-error', 7, null, self::callback(static function ($metadata) use ($reason) {
            self::assertSame($reason, $metadata['reasonCode']);
            self::assertSame(ActivityContext::MAIL_RENDER_FAILED, $metadata['mailStage']);
            self::assertSame('Plain-text body', ActivityContext::MAIL_COMPONENTS[$metadata['mailComponent']]);
            self::assertSame(1, $metadata['twigLine']);
            self::assertArrayNotHasKey('diagnostics', $metadata);
            self::assertStringNotContainsString('private-template.twig', json_encode($metadata));
            self::assertStringNotContainsString('person@example.com', json_encode($metadata));
            self::assertStringNotContainsString('__string_template__', json_encode($metadata));
            self::assertStringNotContainsString('{% set', json_encode($metadata));

            return true;
        }));

        self::assertSame(0, $mailer->sendEmail($form, new RecipientCollection(), $notification));
    }

    public function testRecipientTwigAndBeforeRenderFailuresDoNotPreventLaterSends(): void
    {
        $layout = $this->createStub(FormLayout::class);
        $form = $this->createConfiguredStub(Form::class, ['getId' => 7, 'getLayout' => $layout]);
        $mailer = new MailerService([], $this->createStub(RuleValidator::class));
        $notification = $this->notification();
        $reasons = [];
        $this->activity->expects(self::exactly(3))->method('record')->willReturnCallback(static function ($event, $formId, $submissionId, $metadata) use (&$reasons): void {
            self::assertSame(7, $formId);
            $reasons[] = [$event, $metadata['mailStage'] ?? null, $metadata['reasonCode'] ?? null];
        });
        $recipients = RecipientCollection::fromArray(['{% include "private-template.twig" %}'], isTemplate: true);
        self::assertSame(0, $mailer->sendEmail($form, $recipients, $notification));

        $handler = static fn () => throw new \TypeError('Private answer');
        $mailer->on(MailerService::EVENT_BEFORE_RENDER, $handler);
        $recipients = RecipientCollection::fromArray(['visitor@example.test']);
        self::assertSame(0, $mailer->sendEmail($form, $recipients, $notification));

        $mailer->off(MailerService::EVENT_BEFORE_RENDER, $handler);
        \Craft::$app->mailer = new class {
            public function send($message): bool
            {
                MailerTemplateErrorsTest::assertArrayHasKey('visitor@example.test', $message->getTo());

                return true;
            }
        };
        self::assertSame(1, $mailer->sendEmail($form, $recipients, $notification));

        self::assertSame([
            ['email-error', ActivityContext::MAIL_RECIPIENT_RESOLUTION_FAILED, ActivityContext::MAIL_SANDBOX_DENIED],
            ['email-error', ActivityContext::MAIL_VARIABLES_FAILED, ActivityContext::MAIL_VARIABLES_FAILED],
            ['email-sent', null, null],
        ], $reasons);
    }

    public function testFailingLegacyAlertKeepsTheOriginalFailureAndAllowsTheNextRecipient(): void
    {
        $this->settings->method('getFailedNotificationRecipients')->willReturn(RecipientCollection::fromArray([
            '{{ form.handle == "support" ? "support@example.test" }}',
            '{{ email.value }}',
            '{% include "untrusted.twig" %}',
            '{{ "invalid address" }}',
            'ops@example.test',
        ], isTemplate: true));
        $form = $this->createConfiguredStub(Form::class, ['getId' => 7, 'getHandle' => 'support']);
        $mailer = $this->getMockBuilder(MailerService::class)->disableOriginalConstructor()
            ->onlyMethods(['processRecipients', 'compileTwigVariables', 'compileMessage'])->getMock()
        ;
        $mailer->method('processRecipients')->willReturn(['one@example.test', 'two@example.test']);
        $mailer->method('compileTwigVariables')->willReturn(['private' => 'Private form answer', 'email' => 'visitor@example.test']);
        $message = $this->createMock(Message::class);
        $routes = [];
        $message->expects(self::exactly(2))->method('setTo')->willReturnCallback(static function ($recipients) use (&$routes, $message): Message {
            $routes[] = array_values($recipients);

            return $message;
        });
        $firstRecipient = true;
        $mailer->expects(self::exactly(3))->method('compileMessage')->willReturnCallback(
            static function (NotificationTemplate $template, array $variables) use (&$firstRecipient, $message): Message {
                if ('error-notify' === $template->getHandle()) {
                    self::assertSame('Notification rendering failed', $variables['failureTitle']);
                    self::assertSame(7, $variables['formId']);
                    self::assertStringNotContainsString('Private form answer', json_encode($variables));
                    self::assertStringNotContainsString('one@example.test', json_encode($variables));
                    self::assertSame('cp', \Craft::$app->view->getTemplateMode());

                    return $message;
                }
                self::assertSame('site', \Craft::$app->view->getTemplateMode());
                if ($firstRecipient) {
                    $firstRecipient = false;

                    throw new \RuntimeException('Private form answer one@example.test');
                }

                return $message;
            },
        );
        \Craft::$app->mailer = new class {
            public int $calls = 0;

            public function send($message): bool
            {
                if (1 === ++$this->calls) {
                    throw new \RuntimeException('Alert transport failed');
                }

                return true;
            }
        };
        $events = [];
        $this->activity->expects(self::exactly(2))->method('record')->willReturnCallback(static function ($event) use (&$events): void {
            $events[] = $event;
        });

        self::assertSame(1, $mailer->sendEmail($form, new RecipientCollection(), $this->notification()));
        self::assertSame(['email-error', 'email-sent'], $events);
        self::assertSame([['support@example.test', 'ops@example.test'], ['two@example.test']], $routes);
        self::assertSame(2, \Craft::$app->mailer->calls);
        self::assertSame('cp', \Craft::$app->view->getTemplateMode());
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
