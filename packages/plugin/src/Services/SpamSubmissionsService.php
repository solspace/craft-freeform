<?php

/**
 * Freeform for Craft CMS.
 *
 * @author        Solspace, Inc.
 * @copyright     Copyright (c) 2008-2026, Solspace, Inc.
 *
 * @see           https://docs.solspace.com/craft/freeform
 *
 * @license       https://docs.solspace.com/license-agreement
 */

namespace Solspace\Freeform\Services;

use CraftCms\Cms\Element\Models\Element;
use CraftCms\Cms\Support\Facades\ElementCaches;
use CraftCms\Cms\Support\Facades\Elements;
use CraftCms\Cms\Support\Facades\Search;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Elements\Db\SubmissionQuery;
use Solspace\Freeform\Elements\SpamSubmission;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Fields\Interfaces\NoStorageInterface;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Database\SpamSubmissionHandlerInterface;

class SpamSubmissionsService extends SubmissionsService implements SpamSubmissionHandlerInterface
{
    public function getSubmissionById($id): ?Submission
    {
        return SpamSubmission::find()->id($id)->one();
    }

    /**
     * Takes spam submission, converts it to non-spam submission and runs all necessary processes
     * for non-spam submission.
     */
    public function allowSpamSubmission(SpamSubmission $submission): bool
    {
        $submission->isSpam = false;
        if (!Elements::saveElement($submission, false, false, false)) {
            $submission->isSpam = true;

            return false;
        }

        $this->convertToSubmission($submission);

        // Index immediately: a queued job for SpamSubmission can no longer find the converted element.
        if ($this->getSettingsService()->isUpdateSearchIndexes()) {
            Search::indexElementAttributes($submission);
        }

        ElementCaches::invalidateForElementType(SpamSubmission::class);
        ElementCaches::invalidateForElementType(Submission::class);

        $integrationsQueue = Freeform::getInstance()->integrationsQueue;

        foreach ($submission->getForm()->getLayout()->getFields() as $field) {
            $handle = $field->getHandle();
            if (!$handle || $field instanceof NoStorageInterface) {
                continue;
            }

            try {
                $field->setValue($submission->{$field->getHandle()}->getValue());
            } catch (\Exception) {
            }
        }

        $form = $submission->getForm();
        $form->setSubmission($submission);
        Freeform::getInstance()->submissions->postProcessSubmission($form, $submission);

        $integrationsQueue->deleteTasksBySubmissionId($submission->id);

        return true;
    }

    protected function getFindQuery(): SubmissionQuery
    {
        return SpamSubmission::find();
    }

    protected function convertToSubmission(SpamSubmission $submission): void
    {
        $element = Element::find($submission->id);
        $element->type = Submission::class;
        $element->save();
    }

    protected function findSubmissions(): Builder
    {
        return DB::table(Submission::TABLE_STD.' as submissions')
            ->join('elements as elements', 'elements.id', '=', 'submissions.id')
            ->where('submissions.isSpam', true)
            ->whereNull('elements.dateDeleted')
        ;
    }
}
