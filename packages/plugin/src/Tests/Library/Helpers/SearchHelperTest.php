<?php

namespace Solspace\Freeform\Tests\Library\Helpers;

use craft\events\IndexKeywordsEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Library\Helpers\SearchHelper;

#[CoversClass(SearchHelper::class)]
class SearchHelperTest extends TestCase
{
    private mixed $previousApp;

    protected function setUp(): void
    {
        $this->previousApp = \Craft::$app;
        \Craft::$app = (object) ['language' => 'en-US'];
    }

    protected function tearDown(): void
    {
        \Craft::$app = $this->previousApp;
    }

    #[DataProvider('searchAttributes')]
    public function testFiltersEmptyUnrelatedAttributes(string $attribute, string $keywords, bool $expected): void
    {
        $submission = $this->getMockBuilder(Submission::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getForm'])
            ->getMock()
        ;
        $submission->method('getForm')->willReturn(null);

        $event = new IndexKeywordsEvent([
            'element' => $submission,
            'attribute' => $attribute,
            'keywords' => $keywords,
        ]);

        SearchHelper::alignSearchableAttributes($event);

        self::assertSame($expected, $event->isValid);
    }

    public static function searchAttributes(): iterable
    {
        yield 'custom attribute' => ['test2', 'banana', true];

        yield 'custom numeric keyword' => ['customnumber', '0', true];

        yield 'unrelated form field' => ['otherformfield', '', false];

        yield 'empty title' => ['title', '', true];
    }
}
