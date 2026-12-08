<?php

namespace Solspace\Freeform\Fields\Interfaces;

use Solspace\Freeform\Form\Layout\Layout;

interface NestedLayoutInterface
{
    public function getLayout(): ?Layout;
}
