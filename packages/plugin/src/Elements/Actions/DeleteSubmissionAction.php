<?php

namespace Solspace\Freeform\Elements\Actions;

use CraftCms\Cms\Element\Actions\ElementAction;
use CraftCms\Cms\Element\Contracts\DeleteActionInterface;
use CraftCms\Cms\Element\Queries\Contracts\ElementQueryInterface;
use Solspace\Freeform\Freeform;

class DeleteSubmissionAction extends ElementAction implements DeleteActionInterface
{
    public ?string $confirmationMessage = null;

    public ?string $successMessage = null;

    public bool $hard = false;

    public static function isDestructive(): bool
    {
        return true;
    }

    public function canHardDelete(): bool
    {
        return true;
    }

    public function setHardDelete(): void
    {
        $this->hard = true;
    }

    public function getTriggerLabel(): string
    {
        if ($this->hard) {
            return Freeform::t('Delete selected permanently');
        }

        return Freeform::t('Delete selected...');
    }

    public function getConfirmationMessage(): string
    {
        return $this->confirmationMessage;
    }

    public function performAction(ElementQueryInterface $query): bool
    {
        $service = Freeform::getInstance()->submissions;
        $success = $this->hard ? $service->delete($query, false, true) : $service->deleteWithUndo($query);

        $this->setMessage($this->successMessage);

        return $success;
    }
}
