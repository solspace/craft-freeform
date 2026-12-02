<?php

namespace Solspace\Freeform\Tests\Events\Integrations;

use CraftCms\Cms\Entry\Elements\Entry as CraftEntry;
use CraftCms\Cms\FieldLayout\FieldLayout;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Attributes\Property\Implementations\FieldMapping\FieldMapItem;
use Solspace\Freeform\Attributes\Property\Implementations\FieldMapping\FieldMapping;
use Solspace\Freeform\Events\Integrations\ElementIntegrations\ProcessValueEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Integrations\Elements\Entry\Entry;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Integrations\Types\Elements\ElementIntegration;
use Solspace\Freeform\Tests\Helpers\ArrayEventDispatcher;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

/**
 * Needs the Laravel container (ElementIntegration resolves the dispatcher via `app()`).
 */
#[CoversClass(ElementIntegration::class)]
class ElementIntegrationProcessMappingNativeTest extends TestCase
{
    use UsesCraft6Container;

    private FreeformDispatcher $dispatcher;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        app()->instance(FreeformDispatcher::class, $this->dispatcher);
    }

    public function testProcessMappingDispatchesProcessValueAndHonoursCancel(): void
    {
        $this->dispatcher->listen(
            ProcessValueEvent::class,
            static function (ProcessValueEvent $event): void {
                if ('skipMe' === $event->getHandle()) {
                    $event->isValid = false;
                }

                if ('rename' === $event->getHandle()) {
                    $event->setValue('changed');
                }
            }
        );

        $layout = $this->createMock(FieldLayout::class);
        $layout->method('getCustomFields')->willReturn([]);

        $assigned = [];
        $element = new class($layout, $assigned) extends CraftEntry {
            public function __construct(private FieldLayout $layout, private array &$assigned) {}

            public function getFieldLayout(): ?FieldLayout
            {
                return $this->layout;
            }

            public function __set($name, $value): void
            {
                $this->assigned[$name] = $value;
            }
        };

        $mapping = (new FieldMapping())
            ->add('skipMe', FieldMapItem::TYPE_PRESET, 'skipped')
            ->add('rename', FieldMapItem::TYPE_PRESET, 'original')
            ->add('keep', FieldMapItem::TYPE_PRESET, 'kept')
        ;

        $integration = (new \ReflectionClass(Entry::class))->newInstanceWithoutConstructor();
        (new \ReflectionMethod(ElementIntegration::class, 'processMapping'))
            ->invoke($integration, $element, $this->createMock(Form::class), $mapping)
        ;

        $this->assertArrayNotHasKey('skipMe', $assigned);
        $this->assertSame('changed', $assigned['rename']);
        $this->assertSame('kept', $assigned['keep']);
    }
}
