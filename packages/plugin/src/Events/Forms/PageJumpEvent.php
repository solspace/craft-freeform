<?php

namespace Solspace\Freeform\Events\Forms;

use Solspace\Freeform\Events\FormEventInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Logging\FreeformLogger;

/**
 * Freeform-owned event (no Yii base). Dispatched via {@see FreeformDispatcher}
 * after a page is posted, so listeners can choose which page index to jump to (-999 finishes the form).
 *
 * Replaces the legacy `PageContext::EVENT_PAGE_JUMP` Yii event.
 */
class PageJumpEvent implements FormEventInterface
{
    private ?int $jumpToIndex = null;

    public function __construct(private Form $form) {}

    public function fields(): array
    {
        return ['form'];
    }

    public function getForm(): Form
    {
        return $this->form;
    }

    public function getJumpToIndex(): ?int
    {
        return $this->jumpToIndex;
    }

    public function setJumpToIndex(?int $jumpToIndex = null): void
    {
        $totalPages = \count($this->getForm()->getLayout()->getPages());

        if ($jumpToIndex < $totalPages) {
            $this->jumpToIndex = $jumpToIndex;
        } else {
            Freeform::getInstance()->logger->getLogger(FreeformLogger::CONDITIONAL_RULE)->error(
                Freeform::t(
                    'Form "{form}" did not correctly jump to page index "{pageIndex}"',
                    [
                        'form' => $this->getForm()->getName(),
                        'pageIndex' => $this->jumpToIndex,
                    ]
                ),
                ['form' => $this->getForm()]
            );
        }
    }
}
