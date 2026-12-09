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

use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Fields\AbstractField;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Models\Eloquent\IntegrationsQueueRepository;
use Solspace\Freeform\Models\IntegrationsQueueModel;
use Solspace\Freeform\Records\IntegrationsQueueRecord;

class IntegrationsQueueService extends BaseService
{
    /**
     * Stores necessary additional form data, so integrations could be run asynchronously.
     *
     * @param AbstractField[] $fields
     */
    public function enqueueIntegrations(Submission $submission, array $fields): void
    {
        $this->enqueueMailingListIntegrations($submission, $fields);
    }

    /**
     * Stores necessary form data, so addition to mailing lists could be run asynchronously.
     *
     * @param AbstractField[] $fields
     */
    public function enqueueMailingListIntegrations(Submission $submission, array $fields): void
    {
        // TODO: Refactor this
        return;
        foreach ($fields as $field) {
            // if (!$field instanceof MailingListField) {
            // continue;
            // }

            $isSelected = $field->isHidden() || (bool) $field->getValue();
            if ($isSelected && $field->getEmailFieldHash() && $field->getResourceId()) {
                $task = new IntegrationsQueueModel();
                $task->integrationType = IntegrationsQueueRecord::INTEGRATION_TYPE_EMAIL_MARKETING;
                $task->status = IntegrationsQueueRecord::STATUS_HALTED;
                $task->submissionId = $submission->id;
                $task->fieldHash = $field->getHash();
                $this->save($task);
            }
        }
    }

    /**
     * Process submission integrations that were queued for asynchronously processing.
     *
     * @param int $submissionId
     */
    public function processIntegrations($submissionId): void
    {
        $tasks = $this->getTasksBySubmissionId($submissionId);
        foreach ($tasks as $task) {
            $this->processMailingListIntegration($task);
        }
    }

    /**
     * Process submission mailing lists integrations that were queued for asynchronously processing.
     */
    public function processMailingListIntegration(IntegrationsQueueModel $task): void
    {
        Freeform::getInstance()->emailMarketing->addToMailingList($task);
    }

    /**
     * Stores integration task to DB.
     *
     * @return bool
     */
    public function save(IntegrationsQueueModel $model)
    {
        $isNew = !$model->id;

        if (!$isNew) {
            $record = IntegrationsQueueRecord::findOne(['id' => $model->id]);
        } else {
            $record = new IntegrationsQueueRecord();
        }

        $record->integrationType = $model->integrationType;
        $record->status = $model->status;
        $record->submissionId = $model->submissionId;
        $record->fieldHash = $model->fieldHash;

        $record->validate();
        $model->addErrors($record->getErrors());

        if ($model->errors()->isEmpty()) {
            try {
                DB::transaction(static function () use ($record, $isNew, $model): void {
                    if (IntegrationsQueueRepository::isAvailable()) {
                        $repository = new IntegrationsQueueRepository();
                        $attributes = [
                            'integrationType' => $record->integrationType,
                            'status' => $record->status,
                            'submissionId' => (int) $record->submissionId,
                            'fieldHash' => $record->fieldHash,
                        ];
                        $row = $record->id
                            ? $repository->updateRow((int) $record->id, $attributes)
                            : $repository->createRow($attributes);
                        if (null === $row) {
                            throw new \RuntimeException('Integrations queue Eloquent write returned null.');
                        }
                        IntegrationsQueueRecord::hydrateFromRow($record, $row);
                    } else {
                        $record->save(false);
                    }

                    if ($isNew) {
                        $model->id = $record->id;
                    }
                });

                return true;
            } catch (\Exception $e) {
                throw $e;
            }
        }

        return false;
    }

    /**
     * Gets integrations task from DB.
     *
     * @param int $submissionId
     *
     * @return IntegrationsQueueModel[]
     */
    public function getTasksBySubmissionId($submissionId)
    {
        $result = DB::table('freeform_integrations_queue as integrations_queue')
            ->select([
                'integrations_queue.id',
                'integrations_queue.submissionId',
                'integrations_queue.fieldHash',
                'integrations_queue.integrationType',
                'integrations_queue.status',
            ])
            ->where('submissionId', $submissionId)
            ->get()
            ->map(static fn ($row) => (array) $row)
            ->all()
        ;

        return array_map([$this, 'createTask'], $result);
    }

    /**
     * Deletes integration task from DB.
     *
     * @param mixed $submissionId
     *
     * @return bool
     */
    public function deleteTasksBySubmissionId($submissionId)
    {
        try {
            DB::table('freeform_integrations_queue')
                ->where('submissionId', $submissionId)
                ->delete()
            ;
        } catch (\Throwable) {
            return false;
        }

        return true;
    }

    /**
     * @param mixed $data
     *
     * @return IntegrationsQueueModel
     */
    protected function createTask($data)
    {
        return new IntegrationsQueueModel($data);
    }
}
