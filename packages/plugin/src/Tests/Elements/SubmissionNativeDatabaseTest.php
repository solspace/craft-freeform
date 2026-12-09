<?php

namespace Solspace\Freeform\Tests\Elements;

use CraftCms\Cms\Support\Facades\Template;
use CraftCms\Cms\View\TemplateManager;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Elements\Db\SubmissionQuery;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Fields\Implementations\TextField;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Form\Layout\FormLayout;
use Solspace\Freeform\Form\Settings\Implementations\GeneralSettings;
use Solspace\Freeform\Form\Settings\Settings;
use Solspace\Freeform\Library\Collections\FieldCollection;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

#[CoversClass(Submission::class)]
#[CoversClass(SubmissionQuery::class)]
class SubmissionNativeDatabaseTest extends TestCase
{
    use UsesCraft6Container;

    #[DataProvider('tableNames')]
    public function testTablePrefixTokenIsStrippedForLaravel(string $table, string $expected): void
    {
        self::assertSame($expected, Submission::stripTablePrefixToken($table));
    }

    public static function tableNames(): iterable
    {
        yield 'content table' => ['{{%freeform_submissions_contact_1}}', 'freeform_submissions_contact_1'];

        yield 'submissions table' => [Submission::TABLE, Submission::TABLE_STD];

        yield 'already plain' => ['freeform_submissions', 'freeform_submissions'];
    }

    public function testSubmissionTitleCanRenderBeforeAllFieldsHaveBeenSubmitted(): void
    {
        $general = new GeneralSettings();
        $general->submissionTitle = "{{ firstName|default('Anonymous') }} {{ lastName }}";
        $settings = $this->createStub(Settings::class);
        $settings->method('getGeneral')->willReturn($general);

        $firstName = $this->createStub(TextField::class);
        $firstName->method('getHandle')->willReturn('firstName');
        $lastName = $this->createStub(TextField::class);
        $lastName->method('getHandle')->willReturn('lastName');
        $lastName->method('getValue')->willReturn('Patel');
        $layout = $this->createStub(FormLayout::class);
        $layout->method('getFields')->willReturn(new FieldCollection([$firstName, $lastName]));
        $form = $this->createStub(Form::class);
        $form->method('getSettings')->willReturn($settings);
        $form->method('getLayout')->willReturn($layout);
        $form->method('hasFieldBeenSubmitted')->willReturnCallback(static fn ($field) => $field === $lastName);

        $twig = new Environment(new ArrayLoader(), ['strict_variables' => true]);
        $templates = $this->createStub(TemplateManager::class);
        $templates->method('renderTwigString')->willReturnCallback(
            static fn (string $source, array $context) => $twig->createTemplate($source)->render($context),
        );
        Template::swap($templates);
        $submission = $this->createPartialMock(Submission::class, []);

        self::assertSame('Anonymous Patel', Submission::generateTitle($submission, $form));
    }

    public function testFormsWithStoredContentIgnoreSpamTrashedAndOtherForms(): void
    {
        DB::statement('CREATE TABLE freeform_submissions (id INTEGER PRIMARY KEY, formId INTEGER, isSpam INTEGER)');
        DB::statement('CREATE TABLE elements (id INTEGER PRIMARY KEY, dateDeleted TEXT NULL)');
        DB::table('freeform_submissions')->insert([
            ['id' => 1, 'formId' => 1, 'isSpam' => 0],
            ['id' => 2, 'formId' => 1, 'isSpam' => 0],
            ['id' => 3, 'formId' => 2, 'isSpam' => 1],
            ['id' => 4, 'formId' => 3, 'isSpam' => 0],
            ['id' => 5, 'formId' => 4, 'isSpam' => 0],
        ]);
        DB::table('elements')->insert([
            ['id' => 1, 'dateDeleted' => null],
            ['id' => 2, 'dateDeleted' => null],
            ['id' => 3, 'dateDeleted' => null],
            ['id' => 4, 'dateDeleted' => '2026-01-01 00:00:00'],
            ['id' => 5, 'dateDeleted' => null],
        ]);

        $query = (new \ReflectionClass(SubmissionQuery::class))->newInstanceWithoutConstructor();
        $query->isSpam = false;
        $method = new \ReflectionMethod(SubmissionQuery::class, 'extractFormIdsWithContent');

        self::assertSame([1, 4], $this->ids($method->invoke($query, [1, 2, 3, 4, 9])));

        $query->isSpam = true;
        self::assertSame([2], $this->ids($method->invoke($query, [1, 2, 3, 4])));
    }

    private function ids(array $ids): array
    {
        $ids = array_map('intval', $ids);
        sort($ids);

        return $ids;
    }
}
