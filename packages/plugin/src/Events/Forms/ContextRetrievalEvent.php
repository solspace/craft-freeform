<?php

namespace Solspace\Freeform\Events\Forms;

use Solspace\Freeform\Bundles\Form\Context\Session\Bag\SessionBag;
use Solspace\Freeform\Events\FormEventInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

/**
 * Freeform-owned event (no Yii base). Dispatched via {@see FreeformDispatcher}.
 */
class ContextRetrievalEvent implements FormEventInterface
{
    public function __construct(
        private Form $form,
        private SessionBag $bag,
    ) {}

    public function getForm(): Form
    {
        return $this->form;
    }

    public function getBag(): SessionBag
    {
        return $this->bag;
    }
}
