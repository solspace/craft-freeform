<?php

namespace Solspace\Freeform\Elements\Actions;

use CraftCms\Cms\Element\Actions\ElementAction;
use CraftCms\Cms\Element\Queries\Contracts\ElementQueryInterface;
use CraftCms\Cms\Support\Facades\Elements;
use Illuminate\Validation\Rule;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Freeform;

use function CraftCms\Cms\template;

class SetSubmissionStatusAction extends ElementAction
{
    public ?int $statusId = null;

    public function getTriggerLabel(): string
    {
        return Freeform::t('Set Status');
    }

    public function getRules(): array
    {
        $statusIds = Freeform::getInstance()->statuses->getAllStatusIds();

        return [
            'statusId' => ['required', Rule::in($statusIds)],
        ];
    }

    public function getTriggerHtml(): string
    {
        return template('freeform/_components/fieldTypes/setStatusTrigger', [
            'statuses' => Freeform::getInstance()->statuses->getAllStatuses(),
        ]);
    }

    public function performAction(ElementQueryInterface $query): bool
    {
        /** @var Submission[] $submissions */
        $submissions = $query->all();
        $failCount = 0;
        $undo = Freeform::getInstance()->submissionUndo;
        $undoItems = [];

        static $allowedFormIds;
        if (null === $allowedFormIds) {
            $allowedFormIds = Freeform::getInstance()->forms->getAllowedWriteFormIds();
        }

        try {
            foreach ($submissions as $submission) {
                // Skip if there's nothing to change
                if ((int) $submission->statusId === (int) $this->statusId) {
                    continue;
                }

                if (!\in_array($submission->formId, $allowedFormIds, false)) {
                    ++$failCount;

                    continue;
                }

                $previousStatusId = $submission->statusId;
                $submission->statusId = $this->statusId;

                if (false === Elements::saveElement($submission)) {
                    // Validation error
                    ++$failCount;
                } else {
                    $undoItems[] = $undo->snapshot($submission, 'status', $previousStatusId);
                }
            }
        } finally {
            $undo->recordBatch($undoItems);
        }

        // Did all of them fail?
        if ($failCount === \count($submissions)) {
            if (1 === \count($submissions)) {
                $this->setMessage(Freeform::t('Could not update status due to a validation error.'));
            } else {
                $this->setMessage(Freeform::t('Could not update statuses due to validation errors.'));
            }

            return false;
        }

        if (0 !== $failCount) {
            $this->setMessage(Freeform::t('Status updated, with some failures due to validation errors.'));
        } else {
            if (1 === \count($submissions)) {
                $this->setMessage(Freeform::t('Status updated.'));
            } else {
                $this->setMessage(Freeform::t('Statuses updated.'));
            }
        }

        return true;
    }
}
