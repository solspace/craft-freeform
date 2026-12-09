<?php

namespace Solspace\Freeform\Events\Assets;

use Solspace\Freeform\Events\CancelableArrayableEvent;

class RegisterEvent extends CancelableArrayableEvent
{
    /** Yii view used for registerAssetBundle / registerJs until asset registration replaces it. */
    private object $view;

    /**
     * RegisterEvent constructor.
     */
    public function __construct(object $view)
    {
        $this->view = $view;

        parent::__construct();
    }

    public function fields(): array
    {
        return array_merge(parent::fields(), ['view']);
    }

    public function getView(): object
    {
        return $this->view;
    }
}
