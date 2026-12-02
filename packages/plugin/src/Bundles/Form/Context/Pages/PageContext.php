<?php

namespace Solspace\Freeform\Bundles\Form\Context\Pages;

use Solspace\Freeform\Events\Forms\AfterHandleRequestEvent;
use Solspace\Freeform\Events\Forms\BeforeHandleRequestEvent;
use Solspace\Freeform\Events\Forms\BeforeResetEvent;
use Solspace\Freeform\Events\Forms\BeforeValidateEvent;
use Solspace\Freeform\Events\Forms\HandleRequestEvent;
use Solspace\Freeform\Events\Forms\PageJumpEvent;
use Solspace\Freeform\Events\Forms\ResetEvent;
use Solspace\Freeform\Events\Forms\ValidationEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Form\Layout\Page\Buttons\PageButtons;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\RequestHelper;

class PageContext
{
    /**
     * @deprecated 6.0.0 Listen for {@see PageJumpEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_PAGE_JUMP = 'onPageJump';

    public function __construct(private ?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(BeforeValidateEvent::class, [$this, 'onValidate'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(BeforeHandleRequestEvent::class, [$this, 'handleNavigateBack'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(AfterHandleRequestEvent::class, [$this, 'handleNavigateForward'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(BeforeResetEvent::class, [$this, 'handleReset'])
        ;
    }

    public function onValidate(ValidationEvent $event): void
    {
        $form = $event->getForm();
        if (!$form->isPagePosted()) {
            $event->isValid = false;
        }
    }

    public function handleNavigateBack(HandleRequestEvent $event): void
    {
        $form = $event->getForm();
        $bag = $form->getProperties();

        if ($form->isGraphQLPosted()) {
            return;
        }

        if (!$form->isPagePosted()) {
            return;
        }

        if ($form->isHeadlessPosted()
            && 'back' === $form->getProperties()->get('headlessIntent')
        ) {
            $pageHistory = $bag->get(Form::PROPERTY_PAGE_HISTORY, []);
            $index = array_pop($pageHistory) ?? 0;

            $bag->set(Form::PROPERTY_PAGE_INDEX, $index);
            $bag->set(Form::PROPERTY_PAGE_HISTORY, $pageHistory);
            $form->setPagePosted(false);
            $form->setNavigatingBack(true);

            return;
        }

        $shouldWalkBack = null !== RequestHelper::post(PageButtons::INPUT_NAME_PREVIOUS_PAGE);
        if ($shouldWalkBack) {
            $pageHistory = $bag->get(Form::PROPERTY_PAGE_HISTORY, []);
            $index = array_pop($pageHistory) ?? 0;

            $bag->set(Form::PROPERTY_PAGE_INDEX, $index);
            $bag->set(Form::PROPERTY_PAGE_HISTORY, $pageHistory);
            $form->setPagePosted(false);
            $form->setNavigatingBack(true);
        }
    }

    public function handleNavigateForward(HandleRequestEvent $event): void
    {
        $form = $event->getForm();
        $bag = $form->getProperties();

        $pageIndex = $bag->get(Form::PROPERTY_PAGE_INDEX, 0);
        $pageHistory = $bag->get(Form::PROPERTY_PAGE_HISTORY, []);

        if (!$form->isPagePosted() || !$form->isValid()) {
            return;
        }

        if ('validate' === $form->getProperties()->get('headlessIntent')) {
            return;
        }

        $event = $this->dispatcher()->dispatch(new PageJumpEvent($form));
        $pageJumpIndex = $event->getJumpToIndex();
        if (-999 === $pageJumpIndex) {
            $form->setFinished(true);

            return;
        }

        if (null !== $pageJumpIndex) {
            $pageHistory[] = $pageIndex;
            $pageIndex = $pageJumpIndex;

            $bag->set(Form::PROPERTY_PAGE_INDEX, $pageIndex);
            $bag->set(Form::PROPERTY_PAGE_HISTORY, $pageHistory);

            return;
        }

        $totalPages = \count($form->getPages());
        if ($pageIndex < $totalPages - 1) {
            $pageHistory[] = $pageIndex++;

            $bag->set(Form::PROPERTY_PAGE_INDEX, $pageIndex);
            $bag->set(Form::PROPERTY_PAGE_HISTORY, $pageHistory);

            return;
        }

        if ($pageIndex === $totalPages - 1) {
            $form->setFinished(true);

            return;
        }
    }

    public function handleReset(ResetEvent $event): void
    {
        $form = $event->getForm();
        $bag = $form->getProperties();

        $bag->set(Form::PROPERTY_PAGE_INDEX, 0);
        $bag->set(Form::PROPERTY_PAGE_HISTORY, []);
    }

    private function dispatcher(): FreeformDispatcher
    {
        return $this->dispatcher ??= app(FreeformDispatcher::class);
    }
}
