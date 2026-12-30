<?php

namespace Solspace\Freeform\Tests\Services;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Records\PdfTemplateRecord;
use Solspace\Freeform\Services\MailerService;
use Twig\Environment;
use Twig\Error\SyntaxError;
use Twig\Lexer;
use Twig\Loader\ArrayLoader;
use Twig\Sandbox\SecurityError;
use Twig\Source;
use Twig\TokenStream;

#[CoversClass(MailerService::class)]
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

    public function testApprovedPdfCanUseAnExistingTwigMacro(): void
    {
        $this->useTwig();
        $mailer = (new \ReflectionClass(MailerService::class))->newInstanceWithoutConstructor();
        $body = '{% macro heading() %}<h1>Receipt summary</h1>{% endmacro %}{{ _self.heading() }}';
        $template = new PdfTemplateRecord();
        $template->fileName = 'receipt';
        $template->body = $body;
        self::assertFalse($template->validateRestrictedTwig());
        self::assertNotEmpty($template->getErrors('body'));
        $template->setAdvancedTwigApproval(true);
        $pdf = $mailer->renderSavedPdf($template, []);

        self::assertStringContainsString('Receipt summary', $this->pdfStreams($pdf['content']));

        $template->fileName = 'new-receipt';
        self::assertFalse($template->isAdvancedTwigApproved());
        $this->expectException(SecurityError::class);
        $mailer->renderSavedPdf($template, []);
    }

    public function testFilenameHighlightingScriptDoesNotBreakTheSurroundingTwigTemplate(): void
    {
        $lexer = new Lexer(new Environment(new ArrayLoader()));
        $source = file_get_contents(__DIR__.'/../../templates/pdf-templates/index.twig');

        self::assertInstanceOf(TokenStream::class, $lexer->tokenize(new Source($source, 'pdf-templates')));
    }

    private function useTwig(): void
    {
        $twig = new Environment(new ArrayLoader());
        \Craft::$app = (object) ['view' => new class($twig) {
            public function __construct(private Environment $twig) {}

            public function getTwig(): Environment
            {
                return $this->twig;
            }

            public function renderString(string $template, array $variables = []): string
            {
                return $this->twig->createTemplate($template)->render($variables);
            }
        }];
    }

    private function pdfStreams(string $content): string
    {
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $content, $matches);

        return implode("\n", array_map(static fn ($stream) => @gzuncompress($stream) ?: $stream, $matches[1]));
    }
}
