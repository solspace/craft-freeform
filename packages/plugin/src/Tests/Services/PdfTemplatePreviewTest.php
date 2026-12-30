<?php

namespace Solspace\Freeform\Tests\Services;

use craft\web\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\controllers\pdf\PdfTemplatesController;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Records\PdfTemplateRecord;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\MailerService;
use Twig\Environment;
use Twig\Error\SyntaxError;
use Twig\Lexer;
use Twig\Loader\ArrayLoader;
use Twig\Sandbox\SecurityNotAllowedFunctionError;
use Twig\Source;
use Twig\TokenStream;
use Twig\TwigFunction;
use yii\db\ColumnSchema;
use yii\db\TableSchema;
use yii\web\ForbiddenHttpException;

#[CoversClass(MailerService::class)]
#[CoversClass(PdfTemplatesController::class)]
class PdfTemplatePreviewTest extends TestCase
{
    private mixed $previousApp;

    protected function setUp(): void
    {
        $this->previousApp = \Craft::$app;
    }

    protected function tearDown(): void
    {
        \Craft::$app = $this->previousApp;
    }

    #[TestWith(['receipt-{{ submission.id }}', 'receipt-42.pdf'])]
    #[TestWith(['receipt-{{ submission.id }}.PDF', 'receipt-42.PDF'])]
    public function testCurrentTwigContentsRenderToAPdfWithoutCompilingOrSendingAnEmail(string $fileName, string $expectedName): void
    {
        $this->useTwig();
        $mailer = $this->getMockBuilder(MailerService::class)->disableOriginalConstructor()->onlyMethods(['compileMessage', 'sendEmail'])->getMock();
        $mailer->expects(self::never())->method('compileMessage');
        $mailer->expects(self::never())->method('sendEmail');
        $pdf = $mailer->renderPdf('<h1>Unsaved receipt {{ submission.id }}</h1>', $fileName, ['submission' => ['id' => 42]]);

        self::assertSame($expectedName, $pdf['fileName']);
        self::assertStringStartsWith('%PDF-', $pdf['content']);
        self::assertStringContainsString('Unsaved receipt 42', $this->pdfStreams($pdf['content']));
    }

    public function testTwigErrorsRemainAvailableToThePreviewErrorResponse(): void
    {
        $this->useTwig();
        $mailer = (new \ReflectionClass(MailerService::class))->newInstanceWithoutConstructor();

        $this->expectException(SyntaxError::class);
        $mailer->renderPdf("<h1>Draft</h1>\n{% if %}", 'draft.pdf', []);
    }

    public function testRestrictedBodySupportsStandardTwigAndEscapesFieldContent(): void
    {
        $mailer = (new \ReflectionClass(MailerService::class))->newInstanceWithoutConstructor();
        $pdf = $mailer->renderPdf(
            '<h1>{{ form.name }}</h1>{% for item in items %}{% if item %}<p>{{ item }}</p>{% endif %}{% endfor %}',
            '{{ form.handle }}-{{ submission.id }}',
            ['form' => ['name' => 'Receipt', 'handle' => 'test'], 'submission' => ['id' => 42], 'items' => ['<b>Literal text</b>', '']],
        );

        self::assertSame('test-42.pdf', $pdf['fileName']);
        self::assertStringContainsString('(<b>Literal text</b>)', $this->pdfStreams($pdf['content']));
    }

    #[TestWith(['body', 'PDF attachment body'])]
    #[TestWith(['fileName', 'PDF attachment filename'])]
    public function testRestrictedDraftAndSavedTemplateBothDenyCraftTwigFunctions(string $field, string $sourceName): void
    {
        $this->useTwig();
        $mailer = (new \ReflectionClass(MailerService::class))->newInstanceWithoutConstructor();
        $record = $this->createTemplateRecord();
        $record->{$field} = '{{ max(1, 2) }}';

        foreach ([
            static fn () => $mailer->renderPdf($record->getBody(), $record->fileName, []),
            static fn () => $mailer->renderSavedPdf($record, []),
        ] as $render) {
            try {
                $render();
                self::fail('Restricted PDF rendered a disallowed Twig function.');
            } catch (SecurityNotAllowedFunctionError $error) {
                self::assertSame('max', $error->getFunctionName());
                self::assertSame('Notification: '.$sourceName, $error->getSourceContext()->getName());
            }
        }
    }

    #[TestWith(['body'])]
    #[TestWith(['fileName'])]
    public function testAdvancedRendererRequiresApprovalForBothPartsOfTheSavedSource(string $changedField): void
    {
        $this->useTwig();
        $mailer = (new \ReflectionClass(MailerService::class))->newInstanceWithoutConstructor();
        $record = $this->createTemplateRecord();
        $record->fileName = 'receipt-{{ pdf_test_label(submission.id) }}';
        $record->body = '<h1>Advanced receipt {{ pdf_test_label(submission.id) }}</h1>';
        $record->setAdvancedTwigApproval(true);

        $variables = ['submission' => ['id' => 42]];
        $pdf = $mailer->renderSavedPdf($record, $variables);
        self::assertSame('receipt-test-42.pdf', $pdf['fileName']);
        self::assertStringContainsString('Advanced receipt test-42', $this->pdfStreams($pdf['content']));

        $record->{$changedField} .= ' (updated)';
        self::assertFalse($record->isAdvancedTwigApproved());
        $this->expectException(SyntaxError::class);
        $mailer->renderSavedPdf($record, $variables);
    }

    public function testApprovalCannotBeMassAssignedAndCanBeRevoked(): void
    {
        $record = $this->createTemplateRecord();
        $record->setAdvancedTwigApproval(true);
        self::assertTrue($record->isAdvancedTwigApproved());
        $approval = $record->getAttribute('advancedTwigFingerprint');
        $record->setAdvancedTwigApproval(false);
        $record->setAttributes(['advancedTwigFingerprint' => $approval]);

        self::assertFalse($record->hasAdvancedTwigApproval());
    }

    #[TestWith([true, false, true], 'delegated manager enabling advanced Twig')]
    #[TestWith([true, true, false], 'delegated manager turning advanced Twig off')]
    #[TestWith([false, false, true], 'administrator enabling advanced Twig outside the control panel')]
    public function testSaveRejectsUnauthorizedChangesToAdvancedTwig(bool $cpRequest, bool $approved, bool $enableAdvanced): void
    {
        $record = $this->createTemplateRecord();
        $record->setAdvancedTwigApproval($approved);
        $request = $this->createStub(Request::class);
        $request->method('getIsPost')->willReturn(true);
        $request->method('getIsCpRequest')->willReturn($cpRequest);
        $request->method('post')->willReturn(['fileName' => 'replacement', 'advancedTwig' => $enableAdvanced]);

        \Craft::$app = new class($request, !$cpRequest) {
            public function __construct(public Request $request, private bool $admin) {}

            public function getUser(): object
            {
                return new class($this->admin) {
                    public function __construct(private bool $admin) {}

                    public function getIsAdmin(): bool
                    {
                        return $this->admin;
                    }

                    public function checkPermission(string $permission): bool
                    {
                        return strtolower(Freeform::PERMISSION_PDF_TEMPLATES_MANAGE) === $permission;
                    }
                };
            }

            public function getI18n(): object
            {
                return new class {
                    public function translate(string $category, string $message): string
                    {
                        return $message;
                    }
                };
            }
        };

        $controller = $this->getMockBuilder(PdfTemplatesController::class)->disableOriginalConstructor()->onlyMethods(['getNewOrExistingRecord'])->getMock();
        $controller->method('getNewOrExistingRecord')->willReturn($record);
        $controller->request = $request;

        $this->expectException(ForbiddenHttpException::class);
        $this->expectExceptionMessage('Only admins can change advanced Twig.');

        try {
            $controller->actionSave();
        } finally {
            self::assertSame('receipt', $record->fileName);
        }
    }

    public function testFilenameHighlightingScriptDoesNotBreakTheSurroundingTwigTemplate(): void
    {
        $lexer = new Lexer(new Environment(new ArrayLoader()));
        $source = file_get_contents(__DIR__.'/../../templates/pdf-templates/index.twig');

        self::assertInstanceOf(TokenStream::class, $lexer->tokenize(new Source($source, 'pdf-templates')));
    }

    #[TestWith([[], [], false])]
    #[TestWith([[Freeform::PERMISSION_PDF_TEMPLATES_MANAGE], [12], false])]
    #[TestWith([[Freeform::PERMISSION_PDF_TEMPLATES_MANAGE, Freeform::PERMISSION_SUBMISSIONS_ACCESS], [34], false])]
    #[TestWith([[Freeform::PERMISSION_PDF_TEMPLATES_MANAGE, Freeform::PERMISSION_SUBMISSIONS_ACCESS], ['12'], true])]
    public function testPreviewRequiresTemplateManagementAndReadableSubmissions(array $permissions, array $allowedIds, bool $allowed): void
    {
        $user = new class($permissions) {
            public function __construct(private array $permissions) {}

            public function getIsAdmin(): bool
            {
                return false;
            }

            public function checkPermission(string $permission): bool
            {
                return \in_array($permission, array_map('strtolower', $this->permissions), true);
            }
        };
        $request = $this->createStub(Request::class);
        $request->method('getIsConsoleRequest')->willReturn(false);
        \Craft::$app = new class($user, $request) {
            public function __construct(private object $user, public Request $request) {}

            public function getUser(): object
            {
                return $this->user;
            }
        };
        $forms = $this->createStub(FormsService::class);
        $forms->method('getAllowedReadFormIds')->willReturn($allowedIds);
        $controller = $this->getMockBuilder(PdfTemplatesController::class)->disableOriginalConstructor()->onlyMethods(['getFormsService'])->getMock();
        $controller->method('getFormsService')->willReturn($forms);
        if (!$allowed) {
            $this->expectException(ForbiddenHttpException::class);
        }
        (new \ReflectionMethod(PdfTemplatesController::class, 'requirePreviewPermissions'))->invoke($controller, 12);
        if ($allowed) {
            $this->addToAssertionCount(1);
        }
    }

    private function useTwig(): void
    {
        $twig = new Environment(new ArrayLoader());
        $twig->addFunction(new TwigFunction('pdf_test_label', static fn (int $id): string => 'test-'.$id));
        \Craft::$app = (object) ['view' => new class($twig) {
            public function __construct(private Environment $twig) {}

            public function getTwig(): Environment
            {
                return $this->twig;
            }
        }];
    }

    private function createTemplateRecord(): PdfTemplateRecord
    {
        $record = new class extends PdfTemplateRecord {
            public static function getTableSchema(): TableSchema
            {
                $schema = new TableSchema();
                foreach (['body', 'fileName', 'advancedTwigFingerprint'] as $column) {
                    $schema->columns[$column] = new ColumnSchema(['name' => $column, 'dbType' => 'text']);
                }

                return $schema;
            }
        };
        $record->body = '<h1>Receipt</h1>';
        $record->fileName = 'receipt';

        return $record;
    }

    private function pdfStreams(string $content): string
    {
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $content, $matches);

        return implode("\n", array_map(static fn ($stream) => @gzuncompress($stream) ?: $stream, $matches[1]));
    }
}
