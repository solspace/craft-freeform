<?php

namespace Solspace\Freeform\Tests\Services;

use craft\elements\Asset;
use craft\services\Assets;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Fields\Implementations\FileUpload\FileUploadBundle;
use Solspace\Freeform\Bundles\Form\SaveForm\SaveForm;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Fields\Implementations\FileUploadField;
use Solspace\Freeform\Fields\Implementations\Pro\FileDragAndDropField;
use Solspace\Freeform\Form\Bags\PropertyBag;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Form\Layout\FormLayout;
use Solspace\Freeform\Library\DataObjects\NotificationTemplate;
use Solspace\Freeform\Records\PdfTemplateRecord;
use Solspace\Freeform\Services\MailerService;
use Symfony\Component\Mime\Part\DataPart;
use yii\base\Event;

#[CoversClass(MailerService::class)]
#[CoversClass(Form::class)]
#[CoversClass(FileUploadBundle::class)]
class MailerUploadAttachmentsTest extends TestCase
{
    public function testGeneratedPdfIsAttachedWithItsNameAndBytes(): void
    {
        $record = $this->createStub(PdfTemplateRecord::class);
        $record->method('getBody')->willReturn('<p>PDF</p>');
        $record->method('__get')->with('fileName')->willReturn('receipt.pdf');
        $template = $this->createPartialMock(NotificationTemplate::class, ['getPdfTemplateRecords']);
        $template->method('getPdfTemplateRecords')->willReturn([$record]);
        $template->fromName = 'Sender';
        $template->fromEmail = 'sender@example.test';
        $template->subject = 'New submission';
        $template->body = $template->textBody = 'Receipt attached.';
        $template->includeAttachments = false;

        $mailer = $this->createPartialMock(MailerService::class, ['renderPdf', 'renderString']);
        $mailer->method('renderString')->willReturnArgument(0);
        $pdf = '%PDF-1.4 receipt';
        $mailer->expects(self::once())->method('renderPdf')->with('<p>PDF</p>', 'receipt.pdf', [])
            ->willReturn(['fileName' => 'receipt.pdf', 'content' => $pdf])
        ;

        $previousApp = \Craft::$app;
        \Craft::$app = new class {
            public function getSites(): self
            {
                return $this;
            }

            public function getCurrentSite(): object
            {
                return (object) ['uid' => 'test-site'];
            }

            public function getProjectConfig(): self
            {
                return $this;
            }

            public function get(string $path): array
            {
                return [];
            }
        };

        try {
            [$part] = $mailer->compileMessage($template, [])->getSymfonyEmail()->getAttachments();
            self::assertSame('receipt.pdf', $part->getFilename());
            self::assertSame($pdf, $part->getBody());
            self::assertSame('pdf', $part->getMediaSubtype());
        } finally {
            \Craft::$app = $previousApp;
        }
    }

    #[TestWith([123, true], 'stored submission')]
    #[TestWith([0, true], 'notification job snapshot when storage is disabled')]
    #[TestWith([123, false], 'attachments disabled')]
    public function testNotificationAttachesHydratedUploadsWhenEnabled(int $submissionId, bool $includeAttachments): void
    {
        $layout = new FormLayout();
        $form = $this->getMockBuilder(Form::class)->disableOriginalConstructor()
            ->onlyMethods(['getLayout', 'getProperties', 'getSubmission'])->getMock()
        ;
        $form->method('getLayout')->willReturn($layout);
        $form->method('getProperties')->willReturn(new PropertyBag($form));

        $uploads = [
            21 => [FileUploadField::class, 'uploaded.pdf'],
            22 => [FileDragAndDropField::class, 'dragged.docx'],
        ];
        foreach ($uploads as $id => [$type]) {
            $field = $this->getMockBuilder($type)->setConstructorArgs([$form])
                ->onlyMethods(['getHandle', 'getUid'])->getMock()
            ;
            $field->method('getHandle')->willReturn('upload'.$id);
            $field->method('getUid')->willReturn('upload-uid-'.$id);
            $layout->getFields()->add($field);
        }

        $submission = $this->getMockBuilder(Submission::class)->disableOriginalConstructor()
            ->onlyMethods(['getForm'])->getMock()
        ;
        $submission->method('getForm')->willReturn($form);
        $submission->id = $submissionId;
        $submission->setFormFieldValues(['upload21' => ['21'], 'upload22' => [22]]);

        $template = new NotificationTemplate();
        $template->fromName = 'Sender';
        $template->fromEmail = 'sender@example.test';
        $template->subject = 'New submission';
        $template->body = $template->textBody = 'New submission received.';
        $template->includeAttachments = $includeAttachments;

        $previousApp = \Craft::$app;
        $file = tmpfile();
        $bundle = new FileUploadBundle();

        try {
            $assets = $this->createMock(Assets::class);
            $assetMap = [];
            foreach ($uploads as $id => [, $filename]) {
                $asset = $this->createMock(Asset::class);
                $asset->method('__get')->with('filename')->willReturn($filename);
                $asset->method('getCopyOfFile')->willReturn(stream_get_meta_data($file)['uri']);
                $assetMap[] = [$id, null, $asset];
            }
            $assets->expects($includeAttachments ? self::exactly(2) : self::never())
                ->method('getAssetById')->willReturnMap($assetMap)
            ;
            \Craft::$app = new class($assets) {
                public function __construct(public Assets $assets) {}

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
                    return (object) ['uid' => 'test-site'];
                }
            };
            $mailer = $this->getMockBuilder(MailerService::class)->disableOriginalConstructor()
                ->onlyMethods(['renderString'])->getMock()
            ;
            $mailer->method('renderString')->willReturnArgument(0);

            $form->valuesFromSubmission($submission);
            $message = $mailer->compileMessage($template, [], form: $form);

            self::assertSame($includeAttachments ? ['uploaded.pdf', 'dragged.docx'] : [], array_map(
                static fn (DataPart $attachment) => $attachment->getFilename(),
                $message->getSymfonyEmail()->getAttachments(),
            ));
        } finally {
            Event::off(Form::class, Form::EVENT_AFTER_SUBMIT, [$bundle, 'finalizeFiles']);
            Event::off(FieldInterface::class, FieldInterface::EVENT_TRANSFORM_FROM_POST, [$bundle, 'handleDnDPost']);
            Event::off(FieldInterface::class, FieldInterface::EVENT_TRANSFORM_FROM_POST, [$bundle, 'handleBasicUploadPost']);
            Event::off(FieldInterface::class, FieldInterface::EVENT_TRANSFORM_FROM_STORAGE, [$bundle, 'restorePendingUploads']);
            Event::off(Submission::class, Submission::EVENT_RENDER_TABLE_VALUE, [$bundle, 'renderTableValue']);
            Event::off(SaveForm::class, SaveForm::EVENT_SAVE_FORM, [$bundle, 'prolongUnfinalizedAssets']);
            \Craft::$app = $previousApp;
            fclose($file);
        }
    }
}
