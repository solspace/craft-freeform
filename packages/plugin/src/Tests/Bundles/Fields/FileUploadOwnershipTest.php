<?php

namespace Solspace\Freeform\Tests\Bundles\Fields;

use craft\elements\Asset;
use craft\services\Elements;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Fields\Implementations\FileUpload\FileUploadBundle;
use Solspace\Freeform\Bundles\Form\Context\Request\EditSubmissionContext;
use Solspace\Freeform\Bundles\Form\Security\FormSecret;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\Fields\TransformValueEvent;
use Solspace\Freeform\Fields\Implementations\FileUploadField;
use Solspace\Freeform\Fields\Implementations\Pro\FileDragAndDropField;
use Solspace\Freeform\Form\Bags\PropertyBag;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Records\UnfinalizedFileRecord;
use yii\db\Connection;

#[CoversClass(FileUploadBundle::class)]
#[CoversClass(FormSecret::class)]
class FileUploadOwnershipTest extends TestCase
{
    private Connection $db;
    private mixed $previousCraftApp;
    private mixed $previousYiiApp;
    private Elements $elements;
    private FileUploadBundle $bundle;

    protected function setUp(): void
    {
        $this->previousCraftApp = \Craft::$app;
        $this->previousYiiApp = \Yii::$app;
        $this->elements = $this->createMock(Elements::class);
        $this->bundle = (new \ReflectionClass(FileUploadBundle::class))->newInstanceWithoutConstructor();
        $this->db = new Connection(['dsn' => 'sqlite::memory:', 'schemaCache' => null]);
        $this->db->createCommand()->createTable(UnfinalizedFileRecord::TABLE, [
            'assetId' => 'integer',
            'fieldHandle' => 'text',
            'formToken' => 'text',
        ])->execute();

        \Craft::$app = \Yii::$app = new class($this->db, $this->elements) {
            public function __construct(private Connection $db, private Elements $elements) {}

            public function getDb(): Connection
            {
                return $this->db;
            }

            public function getElements(): Elements
            {
                return $this->elements;
            }

            public function getConfig(): object
            {
                return new class {
                    public function getGeneral(): object
                    {
                        return (object) ['securityKey' => 'freeform-test-key'];
                    }
                };
            }
        };
    }

    protected function tearDown(): void
    {
        $this->db->close();
        \Craft::$app = $this->previousCraftApp;
        \Yii::$app = $this->previousYiiApp;
    }

    public function testDragAndDropKeepsOnlyUploadsForTheCurrentFieldAndSession(): void
    {
        $this->pending(21, 'attachment', 'current');
        $this->pending(22, 'anotherField', 'current');
        $this->pending(23, 'attachment', 'anotherSession');
        $this->pending(24, 'attachment', 'current');

        $uid = 'c89f6d4a-1b94-4d7f-8577-89462e62dd46';
        $asset = $this->createMock(Asset::class);
        $asset->id = 24;
        $this->elements->expects(self::once())->method('getElementByUid')->with($uid, Asset::class)->willReturn($asset);

        $event = new TransformValueEvent($this->field($this->form()), ['21', 22, 23, 25, $uid, 24, ['invalid']]);
        $this->bundle->handleDnDPost($event);

        self::assertSame([21, 24], $event->getValue());
    }

    public function testBasicUploadUsesVerifiedFormStateInsteadOfPostedReferences(): void
    {
        $this->pending(21, 'attachment', 'current');
        $this->pending(22, 'attachment', null);
        $field = $this->field($this->form(), FileUploadField::class);
        $restore = new TransformValueEvent($field, [21, 22, 23]);
        $this->bundle->restorePendingUploads($restore);
        $field->setValue($restore->getValue());

        $event = new TransformValueEvent($field, [24]);
        $this->bundle->handleBasicUploadPost($event);

        self::assertSame([21], $event->getValue());
    }

    public function testDragAndDropCanKeepAnAttachmentFromTheSubmissionBeingEdited(): void
    {
        $submission = $this->createMock(Submission::class);
        $submission->formId = 1;
        $submission->token = 'submission-edit-token';
        $submission->method('getId')->willReturn(10);
        $submission->method('getFormFieldValue')->willReturn([21]);
        $form = $this->form(submission: $submission);
        $form->getProperties()->set(EditSubmissionContext::TOKEN_KEY, $submission->token);
        $event = new TransformValueEvent($this->field($form), [21, 22]);
        $this->bundle->handleDnDPost($event);

        self::assertSame([21], $event->getValue());

        $submission->formId = 2;
        $event->setValue([21]);
        $this->bundle->handleDnDPost($event);

        self::assertSame([], $event->getValue());
    }

    public function testHeadlessUploadTokenAuthorizesOnlyItsFormAndUploadSession(): void
    {
        $form = $this->form();
        $anotherForm = $this->form(2);
        $token = FormSecret::issueHeadlessUploadToken($form);
        $secret = FormSecret::getHeadlessUploadSecret($form, $token);
        self::assertNotNull($secret);
        self::assertNull(FormSecret::getHeadlessUploadSecret($anotherForm, $token));
        self::assertNull(FormSecret::getHeadlessUploadSecret($form, 'client-selected-token'));

        $this->pending(21, 'attachment', $secret);
        $event = new TransformValueEvent($this->field($form), [21]);
        $this->bundle->handleDnDPost($event);
        self::assertSame([], $event->getValue());

        FormSecret::addHeadlessUploadToken($form, $token);
        $event->setValue([21]);
        $this->bundle->handleDnDPost($event);
        self::assertSame([21], $event->getValue());
    }

    private function form(int $id = 1, ?Submission $submission = null): Form
    {
        $form = $this->createMock(Form::class);
        $form->method('getId')->willReturn($id);
        $form->method('getUid')->willReturn('form-'.$id);
        $form->method('getSubmission')->willReturn($submission);
        $form->method('getProperties')->willReturn((new PropertyBag($form))->set(FormSecret::KEY, 'current'));

        return $form;
    }

    /** @param class-string<FileUploadField> $type */
    private function field(Form $form, string $type = FileDragAndDropField::class): FileUploadField
    {
        $field = $this->getMockBuilder($type)->setConstructorArgs([$form])->onlyMethods(['getHandle'])->getMock();
        $field->method('getHandle')->willReturn('attachment');

        return $field;
    }

    private function pending(int $id, string $handle, ?string $secret): void
    {
        $this->db->createCommand()->insert(UnfinalizedFileRecord::TABLE, [
            'assetId' => $id,
            'fieldHandle' => $handle,
            'formToken' => $secret,
        ])->execute();
    }
}
