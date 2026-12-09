<?php

namespace Solspace\Freeform\Tests\Elements;

use CraftCms\Cms\Element\ElementIndexes;
use CraftCms\Cms\Element\ElementSources as ElementSourcesService;
use CraftCms\Cms\Support\Facades\ElementSources;
use CraftCms\Cms\Support\Facades\Template;
use CraftCms\Cms\View\TemplateManager;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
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

    #[TestWith(['status', 'asc', [2, 1]])]
    #[TestWith(['status', 'desc', [1, 2]])]
    #[TestWith(['form', 'asc', [1, 2]])]
    public function testNativeIndexSortsByStatusAndFormNames(string $field, string $direction, array $expected): void
    {
        DB::statement('CREATE TABLE freeform_submissions (id INTEGER PRIMARY KEY, formId INTEGER, statusId INTEGER)');
        DB::statement('CREATE TABLE freeform_forms (id INTEGER PRIMARY KEY, name TEXT)');
        DB::statement('CREATE TABLE freeform_statuses (id INTEGER PRIMARY KEY, name TEXT)');
        DB::table('freeform_submissions')->insert([
            ['id' => 1, 'formId' => 2, 'statusId' => 1],
            ['id' => 2, 'formId' => 1, 'statusId' => 2],
        ]);
        DB::table('freeform_forms')->insert([['id' => 1, 'name' => 'Support'], ['id' => 2, 'name' => 'Contact']]);
        DB::table('freeform_statuses')->insert([['id' => 1, 'name' => 'Open'], ['id' => 2, 'name' => 'Closed']]);

        $sources = $this->createStub(ElementSourcesService::class);
        $sources->method('getAvailableTableAttributes')->willReturn(collect([
            'status' => ['label' => 'Status'],
            'form' => ['label' => 'Form'],
        ]));
        ElementSources::swap($sources);
        $builder = DB::table('freeform_submissions')
            ->join('freeform_forms', 'freeform_forms.id', '=', 'freeform_submissions.formId')
            ->join('freeform_statuses', 'freeform_statuses.id', '=', 'freeform_submissions.statusId')
        ;
        $query = $this->createStub(SubmissionQuery::class);
        $query->method('getQuery')->willReturn($builder);

        (new ElementIndexes($sources))->applySort(Submission::class, $query, '*', [
            ['field' => $field, 'direction' => $direction],
        ]);

        self::assertSame($expected, $builder->pluck('freeform_submissions.id')->all());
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
