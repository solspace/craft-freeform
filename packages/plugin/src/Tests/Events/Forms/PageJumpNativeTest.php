<?php

namespace Solspace\Freeform\Tests\Events\Forms;

use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Form\Context\Pages\PageContext;
use Solspace\Freeform\Bundles\Rules\RuleProvider;
use Solspace\Freeform\Bundles\Rules\RulesBundle;
use Solspace\Freeform\Bundles\Rules\RuleValidator;
use Solspace\Freeform\Events\Forms\AfterHandleRequestEvent;
use Solspace\Freeform\Events\Forms\PageJumpEvent;
use Solspace\Freeform\Form\Bags\PropertyBag;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Form\Layout\FormLayout;
use Solspace\Freeform\Library\Collections\PageCollection;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Serialization\FreeformSerializer;
use Solspace\Freeform\Tests\Helpers\ArrayEventDispatcher;
use yii\base\Event;

#[CoversClass(PageJumpEvent::class)]
#[CoversClass(PageContext::class)]
#[CoversClass(RulesBundle::class)]
class PageJumpNativeTest extends TestCase
{
    public function testEventIsNotYiiBased(): void
    {
        self::assertFalse(is_subclass_of(PageJumpEvent::class, Event::class));
    }

    public function testJumpIndexIsOnlyAcceptedWithinTheLayoutPages(): void
    {
        $event = new PageJumpEvent($this->form(3));

        self::assertNull($event->getJumpToIndex());

        $event->setJumpToIndex(2);
        self::assertSame(2, $event->getJumpToIndex());

        $event->setJumpToIndex(-999);
        self::assertSame(-999, $event->getJumpToIndex());
    }

    public function testRulesBundleListensOnTheDispatcherAndJumpsToThePageFromRules(): void
    {
        $validator = $this->createStub(RuleValidator::class);
        $validator->method('getPageJumpIndex')->willReturn(1);
        $validator->method('isFormSubmittable')->willReturn(false);

        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        new RulesBundle($this->createStub(RuleProvider::class), $validator, $this->createStub(FreeformSerializer::class), $dispatcher);

        self::assertTrue($dispatcher->hasListeners(PageJumpEvent::class));

        $event = $dispatcher->dispatch(new PageJumpEvent($this->form(3)));

        self::assertSame(1, $event->getJumpToIndex());
    }

    public function testRulesBundleFinishesTheFormWhenItIsSubmittable(): void
    {
        $validator = $this->createStub(RuleValidator::class);
        $validator->method('getPageJumpIndex')->willReturn(1);
        $validator->method('isFormSubmittable')->willReturn(true);

        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        new RulesBundle($this->createStub(RuleProvider::class), $validator, $this->createStub(FreeformSerializer::class), $dispatcher);

        $event = $dispatcher->dispatch(new PageJumpEvent($this->form(3)));

        self::assertSame(-999, $event->getJumpToIndex());
    }

    public function testPageContextNavigatesToTheJumpedPageDispatchedByListeners(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        $context = new PageContext($dispatcher);
        $dispatcher->listen(PageJumpEvent::class, static fn (PageJumpEvent $event) => $event->setJumpToIndex(2));

        $form = $this->form(3, posted: true, valid: true);
        $form->getProperties()->set(Form::PROPERTY_PAGE_INDEX, 0);

        $context->handleNavigateForward(new AfterHandleRequestEvent($form, Request::create('/')));

        self::assertSame(2, $form->getProperties()->get(Form::PROPERTY_PAGE_INDEX));
        self::assertSame([0], $form->getProperties()->get(Form::PROPERTY_PAGE_HISTORY));
    }

    public function testPageContextFinishesTheFormWhenAListenerJumpsToTheSubmitSentinel(): void
    {
        $dispatcher = new FreeformDispatcher(new ArrayEventDispatcher());
        $context = new PageContext($dispatcher);
        $dispatcher->listen(PageJumpEvent::class, static fn (PageJumpEvent $event) => $event->setJumpToIndex(-999));

        $form = $this->form(3, posted: true, valid: true);
        $form->expects(self::once())->method('setFinished')->with(true);

        $context->handleNavigateForward(new AfterHandleRequestEvent($form, Request::create('/')));
    }

    private function form(int $pages, bool $posted = false, bool $valid = false): Form
    {
        $pageCollection = $this->createStub(PageCollection::class);
        $pageCollection->method('count')->willReturn($pages);

        $layout = $this->createStub(FormLayout::class);
        $layout->method('getPages')->willReturn($pageCollection);

        $form = $this->createMock(Form::class);
        $form->method('getLayout')->willReturn($layout);
        $form->method('getPages')->willReturn($pageCollection);
        $form->method('isPagePosted')->willReturn($posted);
        $form->method('isValid')->willReturn($valid);
        $form->method('getProperties')->willReturn(new PropertyBag($form));

        return $form;
    }
}
