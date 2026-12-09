<?php

namespace Solspace\Freeform\Library\Templates;

use Solspace\Freeform\Form\Form;

final readonly class TemplateFormValue implements \Stringable
{
    public ?int $id;
    public string $name;
    public string $handle;
    public string $color;
    public string $description;
    public string $type;

    public function __construct(Form $form)
    {
        $this->id = $form->getId();
        $this->name = $form->getName();
        $this->handle = $form->getHandle();
        $this->color = $form->getColor();
        $this->description = $form->getDescription();
        $this->type = $form->getType();
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
