<?php

namespace Solspace\Freeform\Services\Notifications;

use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Events\Notifications\AfterSaveNotificationEvent;
use Solspace\Freeform\Events\Notifications\BeforeSaveNotificationEvent;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Exceptions\Notifications\NotificationException;
use Solspace\Freeform\Library\Helpers\StringHelper;
use Solspace\Freeform\Models\Eloquent\EloquentReadGate;
use Solspace\Freeform\Models\Eloquent\NotificationTemplateRepository;
use Solspace\Freeform\Records\NotificationTemplateRecord;
use Solspace\Freeform\Services\BaseService;

class NotificationDatabaseService extends BaseService implements NotificationsServiceInterface
{
    /** @var null|EloquentReadGate<NotificationTemplateRepository> */
    private ?EloquentReadGate $eloquent = null;

    public function getAll(bool $indexById = true): array
    {
        [$resolved, $rows] = $this->eloquent()->attempt(
            static fn (NotificationTemplateRepository $repository): array => $repository->globalRows(),
            __METHOD__,
        );

        if ($resolved) {
            $records = array_map(NotificationTemplateRecord::fromRow(...), $rows);
        } else {
            $records = NotificationTemplateRecord::find()
                ->where(['formId' => null])
                ->indexBy('id')
                ->all()
            ;
        }

        if (!$indexById) {
            return array_values($records);
        }

        return $records;
    }

    /**
     * Form-specific templates (`formId IS NOT NULL`), as records.
     *
     * @return NotificationTemplateRecord[]
     */
    public function getAllFormSpecific(): array
    {
        [$resolved, $rows] = $this->eloquent()->attempt(
            static fn (NotificationTemplateRepository $repository): array => $repository->formSpecificRows(),
            __METHOD__,
        );

        if ($resolved) {
            return array_values(array_map(NotificationTemplateRecord::fromRow(...), $rows));
        }

        return NotificationTemplateRecord::find()
            ->where(['not', ['formId' => null]])
            ->all()
        ;
    }

    public function getById(mixed $idOrHandle): ?NotificationTemplateRecord
    {
        $isId = is_numeric($idOrHandle);

        [$resolved, $row] = $this->eloquent()->attempt(
            static fn (NotificationTemplateRepository $repository): ?array => $isId
                ? $repository->findRowById((int) $idOrHandle)
                : $repository->findRowByHandle((string) $idOrHandle),
            __METHOD__,
        );

        if ($resolved) {
            return $row ? NotificationTemplateRecord::fromRow($row) : null;
        }

        $conditions = $isId ? ['id' => $idOrHandle] : ['handle' => $idOrHandle];

        return NotificationTemplateRecord::find()->where($conditions)->one();
    }

    /**
     * Test seam / manual override for the Eloquent reader. Pass null to re-evaluate availability.
     */
    public function setEloquentRepository(?NotificationTemplateRepository $repository): void
    {
        $this->eloquent()->set($repository);
    }

    public function save(NotificationTemplateRecord $record): bool
    {
        $isNew = !$record->id;

        // Replace all &nbsp; occurrences with a blank space, since it might mess up
        // Twig parsing. These non-breakable spaces are caused by the HTML editor
        $record->bodyHtml = str_replace('&nbsp;', ' ', $record->bodyHtml);

        app(FreeformDispatcher::class)->dispatch(new BeforeSaveNotificationEvent($record, $isNew));

        $record->validate();

        if ($record->errors()->isEmpty()) {
            try {
                DB::transaction(static function () use ($record, $isNew): void {
                    if (NotificationTemplateRepository::isAvailable()) {
                        $repository = new NotificationTemplateRepository();
                        $attributes = self::eloquentAttributes($record);
                        $row = $isNew
                            ? $repository->createRow($attributes, importUid: $record->uid)
                            : $repository->updateRow((int) $record->id, $attributes);
                        if (null === $row) {
                            throw new \RuntimeException('Notification template Eloquent write returned null.');
                        }
                        NotificationTemplateRecord::hydrateFromRow($record, $row);

                        return;
                    }

                    $record->save(false);
                });

                app(FreeformDispatcher::class)->dispatch(new AfterSaveNotificationEvent($record, $isNew));

                return true;
            } catch (\Exception $e) {
                throw $e;
            }
        }

        return false;
    }

    public function create(string $name): NotificationTemplateRecord
    {
        $record = NotificationTemplateRecord::create();
        $record->name = $name;
        $record->handle = StringHelper::toCamelCase($name);

        $record->validate();

        if ($record->errors()->isNotEmpty()) {
            throw new NotificationException($record->getFirstError('handle'));
        }

        $this->save($record);

        return $record;
    }

    public function delete(mixed $id): bool
    {
        $record = $this->getById($id);
        if (!$record) {
            return false;
        }

        if (NotificationTemplateRepository::isAvailable()) {
            return (new NotificationTemplateRepository())->deleteById((int) $record->id);
        }

        return (bool) $record->delete();
    }

    /**
     * @return EloquentReadGate<NotificationTemplateRepository>
     */
    private function eloquent(): EloquentReadGate
    {
        return $this->eloquent ??= new EloquentReadGate(
            NotificationTemplateRepository::isAvailable(...),
            static fn (): NotificationTemplateRepository => new NotificationTemplateRepository(),
        );
    }

    /**
     * Fillable attributes for {@see NotificationTemplateRepository} writes (validation stays on the AR record).
     *
     * @return array<string, mixed>
     */
    private static function eloquentAttributes(NotificationTemplateRecord $record): array
    {
        return [
            'formId' => $record->formId,
            'wrapperId' => $record->wrapperId,
            'pdfTemplateIds' => \is_array($record->pdfTemplateIds) ? json_encode($record->pdfTemplateIds, \JSON_THROW_ON_ERROR) : $record->pdfTemplateIds,
            'name' => $record->name,
            'handle' => $record->handle,
            'subject' => $record->subject,
            'description' => $record->description,
            'fromName' => $record->fromName,
            'fromEmail' => $record->fromEmail,
            'replyToName' => $record->replyToName,
            'replyToEmail' => $record->replyToEmail,
            'cc' => $record->cc,
            'bcc' => $record->bcc,
            'bodyHtml' => $record->bodyHtml,
            'bodyText' => $record->bodyText,
            'autoText' => $record->autoText,
            'includeAttachments' => $record->includeAttachments,
            'presetAssets' => \is_array($record->presetAssets) ? json_encode($record->presetAssets, \JSON_THROW_ON_ERROR) : $record->presetAssets,
            'allowAdvancedTwig' => (bool) $record->allowAdvancedTwig,
            'sortOrder' => $record->sortOrder,
        ];
    }
}
