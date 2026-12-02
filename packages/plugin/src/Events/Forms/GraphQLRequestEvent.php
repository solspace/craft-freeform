<?php

namespace Solspace\Freeform\Events\Forms;

use Illuminate\Http\Request;
use Solspace\Freeform\Events\CancelableEvent;
use Solspace\Freeform\Events\FormEventInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

/**
 * Freeform-owned cancelable event (no Yii base). Dispatched via {@see FreeformDispatcher}.
 */
class GraphQLRequestEvent extends CancelableEvent implements FormEventInterface
{
    public function __construct(
        private Form $form,
        private Request $request,
        private array $arguments,
    ) {}

    public function fields(): array
    {
        return ['form', 'request', 'arguments'];
    }

    public function getForm(): Form
    {
        return $this->form;
    }

    public function getRequest(): Request
    {
        return $this->request;
    }

    public function getArguments(): array
    {
        return $this->arguments;
    }
}
