<?php

namespace Solspace\Freeform\Services;

use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Models\Eloquent\SubmissionNoteRepository;
use Solspace\Freeform\Records\SoftSubmissionNoteRecord;
use Solspace\Freeform\Records\SubmissionNoteRecord;

class NotesService extends BaseService
{
    /**
     * @param mixed $submissionId
     *
     * @return bool|void
     *
     * @throws \Exception
     */
    public function saveNote($submissionId)
    {
        if (app()->runningInConsole()) {
            return;
        }

        $note = request()->post(SubmissionNoteRecord::NOTE_FIELD_NAME);

        if (null === $note) {
            return;
        }

        $soft = SubmissionNoteRecord::softAvailable();
        $record = $this->findBySubmissionId((int) $submissionId);

        if (!$record) {
            // We will not create a new empty note record
            if (!$note) {
                return true;
            }

            $record = $soft ? new SoftSubmissionNoteRecord() : new SubmissionNoteRecord();
            $record->submissionId = $submissionId;
        }

        $record->note = $note;
        $record->validate();

        if ($record->errors()->isEmpty()) {
            DB::transaction(static function () use ($record, $soft): void {
                if ($soft) {
                    $record->save(false);
                } elseif (SubmissionNoteRepository::isAvailable()) {
                    $repository = new SubmissionNoteRepository();
                    $attributes = [
                        'submissionId' => (int) $record->submissionId,
                        'note' => $record->note,
                    ];
                    $row = $record->id
                        ? $repository->updateRow((int) $record->id, $attributes)
                        : $repository->createRow($attributes);
                    if (null === $row) {
                        throw new \RuntimeException('Submission note Eloquent write returned null.');
                    }
                    SubmissionNoteRecord::hydrateFromRow($record, $row);
                } else {
                    $record->save(false);
                }
            });

            return true;
        }

        return false;
    }

    private function findBySubmissionId(int $submissionId): ?object
    {
        if (SubmissionNoteRecord::softAvailable()) {
            return SoftSubmissionNoteRecord::findOne(['submissionId' => $submissionId]);
        }

        [$resolved, $row] = SubmissionNoteRepository::gate()->attempt(
            static fn (SubmissionNoteRepository $repository): ?array => $repository->findRowBySubmissionId($submissionId),
            __METHOD__,
        );
        if ($resolved) {
            return $row ? SubmissionNoteRecord::fromRow($row) : null;
        }

        return SubmissionNoteRecord::findOne(['submissionId' => $submissionId]);
    }
}
