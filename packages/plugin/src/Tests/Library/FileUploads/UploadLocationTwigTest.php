<?php

namespace Solspace\Freeform\Tests\Library\FileUploads;

use craft\web\Request;
use craft\web\View;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Events\Forms\PersistFormEvent;
use Solspace\Freeform\Fields\Implementations\FileUploadField;
use Solspace\Freeform\Fields\Implementations\Pro\FileDragAndDropField;
use Solspace\Freeform\Fields\Implementations\Pro\TableField;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\FileUploads\UploadLocationTwig;
use Twig\Error\RuntimeError;

#[CoversClass(UploadLocationTwig::class)]
class UploadLocationTwigTest extends TestCase
{
    private mixed $originalApp;

    protected function setUp(): void
    {
        $this->originalApp = \Craft::$app;
        $request = $this->createStub(Request::class);
        $request->method('getIsCpRequest')->willReturn(true);
        \Craft::$app = new class($request) {
            public ?int $userId = null;
            public bool $admin = false;
            public string $language = 'en-US';
            public View $view;

            public function __construct(public Request $request) {}

            public function getUser(): self
            {
                return $this;
            }

            public function getId(): ?int
            {
                return $this->userId;
            }

            public function getIsAdmin(): bool
            {
                return $this->admin;
            }

            public function getI18n(): self
            {
                return $this;
            }

            public function translate(string $category, string $message): string
            {
                return $message;
            }
        };
    }

    protected function tearDown(): void
    {
        \Craft::$app = $this->originalApp;
    }

    #[TestWith([null, 'guest'])]
    #[TestWith([42, '42'])]
    public function testRestrictedLocationSupportsDocumentedVariables(?int $userId, string $accountFolder): void
    {
        \Craft::$app->userId = $userId;
        $form = $this->createStub(Form::class);
        $form->method('getHandle')->willReturn('contact');
        $form->method('getId')->willReturn(18);

        self::assertSame(
            'uploads/contact/18/'.$accountFolder.'/2026/12',
            UploadLocationTwig::render('uploads/{{ form.handle }}/{{ form.id }}/{{ currentUser.id|default("guest") }}/{{ "2026-12-24"|date("Y/m") }}', $form, false),
        );
    }

    public function testUnknownUserPropertyDoesNotCollapseTheFolder(): void
    {
        \Craft::$app->userId = 42;
        $this->expectException(RuntimeError::class);
        UploadLocationTwig::render('uploads/customer-{{ currentUser.customerNumber }}', $this->createStub(Form::class), false);
    }

    public function testEnabledLocationUsesCraftTwig(): void
    {
        $form = $this->createStub(Form::class);
        $source = 'uploads/{{ max(2, 7) }}';
        \Craft::$app->view = $this->createMock(View::class);
        \Craft::$app->view->expects(self::once())->method('renderString')
            ->with($source, ['form' => $form])
            ->willReturn('uploads/7')
        ;

        self::assertSame('uploads/7', UploadLocationTwig::render($source, $form, true));
    }

    public function testUploadLocationEditingOnlyComparesThePath(): void
    {
        $saved = ['defaultUploadLocation' => 'uploads/{{ form.handle }}', 'fileCount' => 4];
        self::assertFalse(UploadLocationTwig::sourceChanged(FileUploadField::class, $saved, array_replace($saved, ['fileCount' => 6])));
        self::assertTrue(UploadLocationTwig::sourceChanged(FileUploadField::class, $saved, array_replace($saved, ['defaultUploadLocation' => 'uploads/other'])));
    }

    public function testTableUploadLocationEditingOnlyComparesFileColumnPaths(): void
    {
        $file = ['type' => TableField::COLUMN_TYPE_FILE, 'metadata' => ['uploadLocation' => 'uploads/{{ form.handle }}']];
        $saved = ['tableLayout' => [$file]];
        $renamed = ['tableLayout' => [$file + ['label' => 'Attachment']]];
        $translated = ['tableLayout' => [array_replace($file, ['metadata' => ['uploadLocation' => 'fichiers/{{ form.handle }}']])]];

        self::assertFalse(UploadLocationTwig::sourceChanged(TableField::class, $saved, $renamed));
        self::assertTrue(UploadLocationTwig::sourceChanged(TableField::class, $saved, $translated));
    }

    #[TestWith([false, false, FileUploadField::class, 'uploads/{{ form.handle }}', null])]
    #[TestWith([false, true, FileDragAndDropField::class, 'uploads/{{ form.handle }}', 'defaultUploadLocation'])]
    #[TestWith([false, false, FileDragAndDropField::class, 'uploads/{{ max(2, 7) }}', 'defaultUploadLocation'])]
    #[TestWith([true, true, FileDragAndDropField::class, 'uploads/{{ max(2, 7) }}', null])]
    #[TestWith([false, false, TableField::class, 'uploads/{{ max(2, 7) }}', 'tableLayout'])]
    public function testBuilderProtectsUploadLocations(bool $admin, bool $advanced, string $type, string $location, ?string $errorField): void
    {
        \Craft::$app->admin = $admin;
        $field = (object) [
            'uid' => 'upload-field',
            'typeClass' => $type,
            'properties' => (object) [UploadLocationTwig::SETTING => $advanced],
        ];
        $translation = (object) [
            'defaultUploadLocation' => $location,
            'tableLayout' => [(object) ['type' => 'file', 'metadata' => (object) ['uploadLocation' => $location]]],
        ];
        $payload = (object) [
            'layout' => (object) ['fields' => [$field]],
            'translations' => [(object) ['fields' => (object) [$field->uid => $translation]]],
        ];
        $errors = UploadLocationTwig::validateBuilder(new PersistFormEvent($payload));

        self::assertSame($errorField ? [$errorField] : [], array_keys($errors[$field->uid] ?? []));
    }
}
