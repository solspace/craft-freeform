<?php

namespace Solspace\Freeform\Events\Forms;

use Solspace\Freeform\Events\FormEventInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Symfony\Component\HttpFoundation\Response;

/**
 * Freeform-owned event (no Yii Event base). Dispatched via {@see FreeformDispatcher}.
 */
class SubmitResponseEvent implements FormEventInterface
{
    public function __construct(
        private Form $form,
        private Response $response,
    ) {}

    public function fields(): array
    {
        return ['form', 'response'];
    }

    public function getForm(): Form
    {
        return $this->form;
    }

    public function getResponse(): Response
    {
        return $this->response;
    }

    public function setResponse(Response $response): self
    {
        $this->response = $response;

        return $this;
    }
}
