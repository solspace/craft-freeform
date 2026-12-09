<?php

namespace Solspace\Freeform\Elements\Actions;

use CraftCms\Cms\Element\Actions\ElementAction;
use CraftCms\Cms\Element\Queries\Contracts\ElementQueryInterface;
use Solspace\Freeform\Freeform;

class DeleteAllSubmissionsAction extends ElementAction
{
    public string $confirmationMessage;

    public string $successMessage;

    public function getTriggerLabel(): string
    {
        return Freeform::t('Delete All...');
    }

    public static function isDestructive(): bool
    {
        return true;
    }

    public function getConfirmationMessage(): string
    {
        return $this->confirmationMessage;
    }

    public function performAction(ElementQueryInterface $query): bool
    {
        $query->id(null);

        $success = Freeform::getInstance()->submissions->deleteWithUndo($query);

        $this->setMessage($this->successMessage);

        return $success;
    }
}
