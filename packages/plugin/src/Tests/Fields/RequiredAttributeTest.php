<?php

namespace Solspace\Freeform\Tests\Fields;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Fields\AbstractField;
use Solspace\Freeform\Fields\Implementations\EmailField;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Attributes\Attributes;

#[CoversClass(AbstractField::class)]
class RequiredAttributeTest extends TestCase
{
    #[TestWith([true, false, ['data-required' => true]])]
    #[TestWith([true, true, ['required' => true]])]
    #[TestWith([false, false, []])]
    #[TestWith([false, true, []])]
    public function testRequiredAttributesUseValidHtmlAttributeNames(bool $required, bool $native, array $expected): void
    {
        $field = $this->getMockBuilder(EmailField::class)
            ->setConstructorArgs([$this->createMock(Form::class)])
            ->onlyMethods(['isRequired'])
            ->getMock()
        ;
        $field->method('isRequired')->willReturn($required);
        $field->getParameters()->add('useRequiredAttribute', $native);

        $attribute = (new \ReflectionMethod(AbstractField::class, 'getRequiredAttribute'))->invoke($field);

        self::assertSame($expected, (new Attributes())->set($attribute, true)->toHtmlTagArray());
    }
}
