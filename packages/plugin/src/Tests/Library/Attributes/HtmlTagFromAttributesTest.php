<?php

namespace Solspace\Freeform\Tests\Library\Attributes;

use CraftCms\Cms\Support\Html;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Attributes\Attributes;

#[CoversClass(Html::class)]
#[CoversClass(Attributes::class)]
class HtmlTagFromAttributesTest extends TestCase
{
    public function testRendersLegacyCustomAttributeNames(): void
    {
        $attributes = new Attributes([
            ' data-example ' => 'demo',
            'invalid name' => 'ignored',
            '   ' => 'ignored',
            ':class' => 'binding',
        ]);

        self::assertSame(' data-example="demo" :class="binding"', (string) $attributes);
        self::assertSame(
            '<input data-example="demo" :class="binding">',
            Html::tag('input', '', $attributes->toHtmlTagArray()),
        );
    }

    public function testNormalizesAttributeNamesAfterTwigRendering(): void
    {
        $attributes = new Attributes([
            ' {{ attributeName }} ' => 'demo',
            '{{ invalidName }}' => 'ignored',
        ]);

        self::assertSame(
            ['data-example' => 'demo'],
            $attributes->toHtmlTagArray([
                'attributeName' => 'data-example',
                'invalidName' => 'invalid name',
            ]),
        );
    }

    public function testConvertsAttributesWhenUsingToHtmlTag(): void
    {
        $attributes = new Attributes();
        $attributes
            ->set('data-null', null)
            ->set('data-boolean', true)
            ->set('data-boolean-false', false)
            ->set('text', 'text value')
            ->set('empty-text', '')
            ->set('number-value', 123)
            ->set('void')
            ->set('array-value', ['one', 'two', 'three'])
        ;

        $this->assertEquals(
            ' data-null data-boolean text="text value" empty-text="" number-value="123" void array-value="one two three"',
            (string) $attributes
        );

        $this->assertEquals(
            '<div data-null data-boolean text="text value" empty-text number-value="123" void array-value="one two three">content</div>',
            Html::tag('div', 'content', $attributes->toHtmlTagArray())
        );
    }
}
