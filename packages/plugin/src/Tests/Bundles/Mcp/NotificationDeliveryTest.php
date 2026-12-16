<?php

namespace Solspace\Freeform\Tests\Bundles\Mcp;

use Mcp\Exception\ToolCallException;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Mcp\NotificationDelivery;
use Solspace\Freeform\Bundles\Rules\ConditionValidator;
use Solspace\Freeform\Bundles\Rules\Types\NotificationRuleValidator;
use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Rules\Condition;
use Solspace\Freeform\Library\Rules\ConditionCollection;
use Solspace\Freeform\Library\Rules\Types\NotificationRule;
use Solspace\Freeform\Notifications\Types\Conditional\Conditional;

#[CoversNothing]
class NotificationDeliveryTest extends TestCase
{
    public function testCampValuesAndEmptyChecks(): void
    {
        $routes = [];
        for ($i = 0; $i < 30; ++$i) {
            $routes[] = ['field' => 'camp', 'operator' => 'equals', 'value' => (string) $i];
        }
        self::assertSame($routes, NotificationDelivery::conditions($routes, 'or'));
        $empty = ['field' => 'email', 'operator' => Condition::TYPE_IS_EMPTY];
        self::assertSame([$empty + ['value' => '']], NotificationDelivery::conditions([$empty], 'and'));
    }

    public function testMalformedRoutesAreRejected(): void
    {
        $item = ['field' => 'camp', 'operator' => 'contains', 'value' => 'north'];
        foreach ([
            [[], 'or'],
            [[$item], 'xor'],
            [array_fill(0, 51, $item), 'and'],
            [[['operator' => 'bogus'] + $item], 'and'],
            [[['field' => 'camp', 'operator' => 'equals']], 'and'],
            [[['field' => ''] + $item], 'and'],
            [[['value' => '{{ camp }}'] + $item], 'and'],
        ] as [$conditions, $combinator]) {
            try {
                NotificationDelivery::conditions($conditions, $combinator);
                self::fail('Accepted invalid notification conditions.');
            } catch (ToolCallException $exception) {
                self::assertNotEmpty($exception->getMessage());
            }
        }
    }

    public function testDeliveryReviewAcceptsExistingBuilderOperators(): void
    {
        $field = $this->createStub(FieldInterface::class);
        $form = $this->createMock(Form::class);
        $form->expects(self::exactly(2))->method('get')->willReturn($field);
        $conditions = [
            ['field' => 'location', 'operator' => Condition::TYPE_IS_ONE_OF, 'value' => '["north","south"]'],
            ['field' => 'quantity', 'operator' => Condition::TYPE_GREATER_THAN, 'value' => '10'],
        ];

        $review = new \ReflectionMethod(NotificationDelivery::class, 'validateStoredRule');
        $review->invoke(null, $form, $conditions, 'and');

        $this->expectException(ToolCallException::class);
        NotificationDelivery::conditions($conditions, 'and');
    }

    public function testFreeformEvaluatesOnlyMatchingCampRoutes(): void
    {
        $field = $this->createStub(FieldInterface::class);
        $field->method('getValue')->willReturn('camp-12');
        $form = $this->createStub(Form::class);
        $form->method('get')->willReturn($field);
        $validator = new NotificationRuleValidator(new ConditionValidator());
        $matches = [];
        for ($inbox = 0; $inbox < 11; ++$inbox) {
            $items = [];
            for ($camp = $inbox; $camp < 30; $camp += 11) {
                $items[] = ['field' => 'camp', 'operator' => 'equals', 'value' => 'camp-'.$camp];
            }
            $conditions = new ConditionCollection();
            foreach (NotificationDelivery::conditions($items, 'or') as $item) {
                $conditions->add(new Condition($item['value'], $field, $item['operator'], $item['value']));
            }
            $rule = new NotificationRule($inbox, 'route-'.$inbox, 'or', $conditions);
            $rule->setSend(true);
            $notification = $this->createStub(Conditional::class);
            $notification->method('getRule')->willReturn($rule);
            if ($validator->isPassing($notification, $form)) {
                $matches[] = $inbox;
            }
        }
        self::assertSame([1], $matches);
    }
}
