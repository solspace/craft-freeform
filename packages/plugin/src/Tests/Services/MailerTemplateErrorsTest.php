<?php

namespace Solspace\Freeform\Tests\Services;

use craft\config\GeneralConfig;
use craft\elements\Asset;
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
use Twig\Environment;
use Twig\Error\Error as TwigError;
use Twig\Error\LoaderError;
use Twig\Error\RuntimeError;
use Twig\Error\SyntaxError;
use Twig\Loader\ArrayLoader;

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
        \Yii::$app = (object) ['loadedModules' => [Freeform::class => $plugin], 'charset' => 'UTF-8'];
        \Craft::$app = new class($this->twig) {
            public self $view;
            public Assets $assets;
            public Request $request;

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
