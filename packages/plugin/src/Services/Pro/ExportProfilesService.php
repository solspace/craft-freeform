<?php

namespace Solspace\Freeform\Services\Pro;

use CraftCms\Cms\Cms;
use CraftCms\Cms\Support\Facades\ProjectConfig;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Bundles\Export\Collections\FieldDescriptorCollection;
use Solspace\Freeform\Bundles\Export\Implementations\Csv\ExportCsv;
use Solspace\Freeform\Bundles\Export\Implementations\Csv\ExportRawCsv;
use Solspace\Freeform\Bundles\Export\Implementations\Excel\ExportExcel;
use Solspace\Freeform\Bundles\Export\Implementations\Json\ExportJson;
use Solspace\Freeform\Bundles\Export\Implementations\Text\ExportText;
use Solspace\Freeform\Bundles\Export\Implementations\Xml\ExportXml;
use Solspace\Freeform\Bundles\Export\SubmissionExportInterface;
use Solspace\Freeform\Elements\Db\SubmissionQuery;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\Export\Profiles\AfterDeleteEvent;
use Solspace\Freeform\Events\Export\Profiles\AfterSaveEvent;
use Solspace\Freeform\Events\Export\Profiles\BeforeDeleteEvent;
use Solspace\Freeform\Events\Export\Profiles\BeforeSaveEvent;
use Solspace\Freeform\Events\Export\Profiles\RegisterExporterEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Configuration\ExportFormatting;
use Solspace\Freeform\Library\DataObjects\ExportSettings;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Exceptions\FreeformException;
use Solspace\Freeform\Library\Helpers\SitesHelper;
use Solspace\Freeform\Models\Eloquent\EloquentReadGate;
use Solspace\Freeform\Models\Eloquent\ExportProfileRepository;
use Solspace\Freeform\Models\Pro\ExportProfileModel;
use Solspace\Freeform\Records\Pro\ExportNotificationRecord;
use Solspace\Freeform\Records\Pro\ExportProfileRecord;
use Solspace\Freeform\Records\Pro\ExportSettingRecord;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

use function CraftCms\Cms\craftAuth;

/** Plain service. */
class ExportProfilesService
{
    /**
     * @deprecated 6.0.0 Listen for {@see BeforeSaveEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_BEFORE_SAVE = 'beforeSave';

    /**
     * @deprecated 6.0.0 Listen for {@see AfterSaveEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_AFTER_SAVE = 'afterSave';

    /**
     * @deprecated 6.0.0 Listen for {@see BeforeDeleteEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_BEFORE_DELETE = 'beforeDelete';

    /**
     * @deprecated 6.0.0 Listen for {@see AfterDeleteEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_AFTER_DELETE = 'afterDelete';

    /**
     * @deprecated 6.0.0 Listen for {@see RegisterExporterEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_REGISTER_EXPORTER = 'registerExporter';

    /** @var ExportProfileModel[] */
    private static $profileCache;
    private static $allProfilesLoaded;
    private static $exporters;

    /** @var null|EloquentReadGate<ExportProfileRepository> */
    private ?EloquentReadGate $eloquent = null;

    public function getExporters(): array
    {
        if (null === self::$exporters) {
            $event = new RegisterExporterEvent();

            $event
                ->addExporter('excel', ExportExcel::class)
                ->addExporter(ExportCsv::TYPE, ExportCsv::class)
                ->addExporter(ExportRawCsv::TYPE, ExportRawCsv::class)
                ->addExporter('json', ExportJson::class)
                ->addExporter('xml', ExportXml::class)
                ->addExporter('text', ExportText::class)
            ;

            $event = app(FreeformDispatcher::class)->dispatch($event);

            self::$exporters = $event->getExporters();
        }

        return self::$exporters;
    }

    public function getExporterTypes(): array
    {
        $types = [];
        foreach ($this->getExporters() as $type => $exporterClass) {
            $types[$type] = $exporterClass::getLabel();
        }

        return $types;
    }

    /** @return list<int> */
    public function getReadableFormIds(): array
    {
        $forms = Freeform::getInstance()->forms;
        $allowed = array_map('intval', $forms->getAllowedReadFormIds());
        if (!SitesHelper::isEnabled()) {
            return array_values($allowed);
        }

        $sites = SitesHelper::getEditableSiteHandles();
        if (!$sites) {
            return [];
        }

        $formIds = array_map(static fn (Form $form) => $form->getId(), $forms->getAllForms(sites: $sites));

        return array_values(array_intersect($allowed, $formIds));
    }

    public function requireReadableForm(?int $formId, bool $currentSite = false): void
    {
        if (!\in_array($formId, $this->getReadableFormIds(), true)) {
            throw new AccessDeniedHttpException('User is not permitted to read submissions for this form.');
        }

        if ($currentSite && SitesHelper::isEnabled() && !\in_array(SitesHelper::getCurrentCpPageSiteHandle(), SitesHelper::getEditableSiteHandles() ?? [], true)) {
            throw new AccessDeniedHttpException('User is not permitted to export submissions for this site.');
        }
    }

    public function getAllowedExporterTypes(ExportProfileModel $profile): array
    {
        $types = $this->getExporterTypes();
        if (null === $profile->allowedExportTypes) {
            return $types;
        }

        return array_intersect_key($types, array_flip(array_filter($profile->allowedExportTypes, 'is_string')));
    }

    public function isExportTypeAllowed(ExportProfileModel $profile, string $type): bool
    {
        return \array_key_exists($type, $this->getAllowedExporterTypes($profile));
    }

    public function validateAllowedExportTypes(ExportProfileModel $profile): bool
    {
        if (null === $profile->allowedExportTypes) {
            return true;
        }

        if (!$profile->allowedExportTypes) {
            $profile->addError('allowedExportTypes', Freeform::t('Select at least one export format.'));

            return false;
        }

        $types = $this->getExporterTypes();
        foreach ($profile->allowedExportTypes as $type) {
            if (!\is_string($type) || !\array_key_exists($type, $types)) {
                $profile->addError('allowedExportTypes', Freeform::t('Select valid export formats.'));

                return false;
            }
        }

        foreach ($profile->id ? $this->getActiveNotificationsForProfile($profile->id) : [] as $notification) {
            if (!\in_array($notification->fileType, $profile->allowedExportTypes, true)) {
                $profile->addError('allowedExportTypes', Freeform::t(
                    'The {format} format is used by the active export notification "{name}". Update or disable that notification before removing this format.',
                    ['format' => $types[$notification->fileType] ?? $notification->fileType, 'name' => $notification->name]
                ));
            }
        }

        return !$profile->errors()->has('allowedExportTypes');
    }

    public function createProfileExporter(string $type, ExportProfileModel $profile): SubmissionExportInterface
    {
        if (!$this->isExportTypeAllowed($profile, $type)) {
            throw new BadRequestHttpException(Freeform::t('The selected export format is not allowed for this profile.'));
        }

        return $this->createExporter($type, $profile->getForm(), $profile->getQuery(), $profile->getFieldDescriptors(), $this->getExportSettings($profile->formatting));
    }

    /**
     * @return ExportProfileModel[]
     */
    public function getAllProfiles(): array
    {
        if (null === self::$profileCache || !self::$allProfilesLoaded) {
            self::$profileCache = [];

            [$resolved, $items] = $this->eloquent()->attempt(
                static fn (ExportProfileRepository $repository): array => $repository->allRows(),
                __METHOD__,
            );
            if (!$resolved) {
                $items = $this->profileRows();
            }

            foreach ($items as $data) {
                $model = $this->createExportProfile($data);

                self::$profileCache[$model->id] = $model;
            }

            self::$allProfilesLoaded = true;
        }

        return self::$profileCache;
    }

    public function getAllNamesById(): array
    {
        return DB::table('freeform_export_profiles')
            ->orderBy('id')
            ->pluck('name', 'id')
            ->all()
        ;
    }

    public function getProfileById(int $id): ?ExportProfileModel
    {
        if (null === self::$profileCache || !isset(self::$profileCache[$id])) {
            if (null === self::$profileCache) {
                self::$profileCache = [];
            }

            [$resolved, $data] = $this->eloquent()->attempt(
                static fn (ExportProfileRepository $repository): ?array => $repository->findRowById($id),
                __METHOD__,
            );
            if (!$resolved) {
                $row = DB::table('freeform_export_profiles as export_profiles')
                    ->select([
                        'export_profiles.id',
                        'export_profiles.formId',
                        'export_profiles.name',
                        'export_profiles.limit',
                        'export_profiles.dateRange',
                        'export_profiles.rangeStart',
                        'export_profiles.rangeEnd',
                        'export_profiles.fields',
                        'export_profiles.filters',
                        'export_profiles.statuses',
                        'export_profiles.allowedExportTypes',
                        'export_profiles.formatting',
                    ])
                    ->where('id', $id)
                    ->first()
                ;
                $data = $row ? (array) $row : null;
            }

            $model = null;
            if ($data) {
                $model = $this->createExportProfile($data);
            }

            self::$profileCache[$id] = $model;
        }

        return self::$profileCache[$id];
    }

    /**
     * Test seam / manual override for the Eloquent reader. Pass null to re-evaluate availability.
     */
    public function setEloquentRepository(?ExportProfileRepository $repository): void
    {
        $this->eloquent()->set($repository);
    }

    public function save(ExportProfileModel $model): bool
    {
        if (!ExportFormatting::isValid($model->formatting)) {
            $model->addError('formatting', Freeform::t('Choose valid export formatting options.'));

            return false;
        }
        if (!$this->validateAllowedExportTypes($model)) {
            return false;
        }

        $isNew = !$model->id;

        if (!$isNew) {
            $record = ExportProfileRecord::findOne(['id' => $model->id]);

            if (!$record) {
                throw new NotFoundHttpException(Freeform::t('Export Profile with ID {id} not found', ['id' => $model->id]));
            }
        } else {
            $record = new ExportProfileRecord();
        }

        $record->name = $model->name;
        $record->formId = $model->formId;
        $record->limit = $model->limit;
        $record->dateRange = $model->dateRange;
        $record->rangeStart = $model->rangeStart;
        $record->rangeEnd = $model->rangeEnd;
        $record->fields = $model->fields;
        $record->filters = $model->filters;
        $record->statuses = $model->statuses;
        $record->allowedExportTypes = $model->allowedExportTypes;
        $record->formatting = $model->formatting;

        $record->validate();
        $model->addErrors($record->getErrors());

        $beforeSaveEvent = new BeforeSaveEvent($model, $isNew);
        app(FreeformDispatcher::class)->dispatch($beforeSaveEvent);

        if ($beforeSaveEvent->isValid && $model->errors()->isEmpty()) {
            try {
                DB::transaction(static function () use ($record, $model, $isNew): void {
                    if (ExportProfileRepository::isAvailable()) {
                        $repository = new ExportProfileRepository();
                        $attributes = self::eloquentAttributes($record);
                        $row = $isNew
                            ? $repository->createRow($attributes)
                            : $repository->updateRow((int) $record->id, $attributes);
                        if (null === $row) {
                            throw new \RuntimeException('Export profile Eloquent write returned null.');
                        }
                        ExportProfileRecord::hydrateFromRow($record, $row);
                    } else {
                        $record->save(false);
                    }

                    if (!$model->id) {
                        $model->id = $record->id;
                    }
                });

                self::$profileCache[$model->id] = $model;

                app(FreeformDispatcher::class)->dispatch(new AfterSaveEvent($model, $isNew));

                return true;
            } catch (\Exception $e) {
                throw $e;
            }
        }

        return false;
    }

    public function deleteById($id): bool
    {
        $model = $this->getProfileById($id);

        if (!$model) {
            return false;
        }

        $beforeDeleteEvent = new BeforeDeleteEvent($model);
        app(FreeformDispatcher::class)->dispatch($beforeDeleteEvent);

        if (!$beforeDeleteEvent->isValid) {
            return false;
        }

        try {
            $affectedRows = DB::transaction(static function () use ($model): int {
                return DB::table('freeform_export_profiles')->where('id', $model->id)->delete();
            });

            app(FreeformDispatcher::class)->dispatch(new AfterDeleteEvent($model));

            return (bool) $affectedRows;
        } catch (\Exception $exception) {
            throw $exception;
        }
    }

    public function getQuickExportFormatting(?int $userId = null): array
    {
        $userId ??= craftAuth()->id();
        $record = $userId ? ExportSettingRecord::findOne(['userId' => $userId]) : null;

        return ExportFormatting::normalize($record?->formatting);
    }

    public function getExportSettings(?array $formatting = null): ExportSettings
    {
        $timezone = ProjectConfig::get('plugins.freeform.export.timezone') ?? Cms::timezone();
        if ($timezone instanceof \DateTimeZone) {
            $timezone = $timezone->getName();
        }

        return ExportSettings::fromFormatting($formatting ?? $this->getQuickExportFormatting(), $timezone);
    }

    public function getSubmissionForExport(SubmissionQuery $query): Submission
    {
        // Inspect every selected form before loading content, which can infer a single form from the IDs.
        $formIds = (clone $query)
            ->skipContent(true)
            ->column(Submission::TABLE_STD.'.formId')
        ;

        if (\count(array_unique($formIds)) > 1) {
            throw new BadRequestHttpException(Freeform::t('Submissions from multiple forms cannot be exported together. Please select submissions from a single form and try again.'));
        }

        if (!$formIds) {
            throw new FreeformException(Freeform::t('No submissions found'));
        }

        $submission = $query->skipContent(false)->one();
        if (!$submission instanceof Submission) {
            throw new FreeformException(Freeform::t('No submissions found'));
        }

        return $submission;
    }

    public function createExporter(
        string $type,
        Form $form,
        SubmissionQuery $query,
        FieldDescriptorCollection $fieldDescriptors,
        ?ExportSettings $settings = null,
    ): SubmissionExportInterface {
        $exporters = $this->getExporters();
        if (!isset($exporters[$type])) {
            throw new FreeformException("Cannot export type `{$type}`");
        }

        $class = $exporters[$type];

        return new $class($form, $query, $fieldDescriptors, $settings ?? $this->getExportSettings());
    }

    public function export(SubmissionExportInterface $exporter, Form $form): StreamedResponse
    {
        $fileName = \sprintf(
            '%s submissions %s.%s',
            $form->getName(),
            date('Y-m-d H:i', time()),
            $exporter->getFileExtension()
        );

        $resource = \tmpfile();
        $exporter->export($resource);

        return $this->streamFile($resource, $fileName, $exporter->getMimeType());
    }

    public function outputFile($file, string $fileName, string $contentType): never
    {
        $this->streamFile($file, $fileName, $contentType)->send();

        exit;
    }

    /** @return ExportNotificationRecord[] */
    protected function getActiveNotificationsForProfile(int $profileId): array
    {
        return ExportNotificationRecord::find()->where(['profileId' => $profileId, 'enabled' => true])->all();
    }

    private function streamFile($file, string $fileName, string $contentType): StreamedResponse
    {
        rewind($file);

        return response()->streamDownload(
            static function () use ($file) {
                try {
                    fpassthru($file);
                } finally {
                    fclose($file);
                }
            },
            $fileName,
            ['Content-Type' => $contentType],
        );
    }

    /**
     * @return EloquentReadGate<ExportProfileRepository>
     */
    private function eloquent(): EloquentReadGate
    {
        return $this->eloquent ??= new EloquentReadGate(
            ExportProfileRepository::isAvailable(...),
            static fn (): ExportProfileRepository => new ExportProfileRepository(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function eloquentAttributes(ExportProfileRecord $record): array
    {
        $encode = static function (mixed $value): mixed {
            if (\is_array($value)) {
                return json_encode($value);
            }

            return $value;
        };

        return [
            'formId' => (int) $record->formId,
            'name' => $record->name,
            'limit' => $record->limit,
            'dateRange' => $record->dateRange,
            'rangeStart' => $record->rangeStart,
            'rangeEnd' => $record->rangeEnd,
            'fields' => $encode($record->fields),
            'filters' => $encode($record->filters),
            'statuses' => $encode($record->statuses),
            'allowedExportTypes' => $encode($record->allowedExportTypes),
            'formatting' => $encode($record->formatting),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function profileRows(): array
    {
        return DB::table('freeform_export_profiles as export_profiles')
            ->select([
                'export_profiles.id',
                'export_profiles.formId',
                'export_profiles.name',
                'export_profiles.limit',
                'export_profiles.dateRange',
                'export_profiles.rangeStart',
                'export_profiles.rangeEnd',
                'export_profiles.fields',
                'export_profiles.filters',
                'export_profiles.statuses',
                'export_profiles.allowedExportTypes',
                'export_profiles.formatting',
            ])
            ->orderBy('export_profiles.id')
            ->get()
            ->map(static fn ($row) => (array) $row)
            ->all()
        ;
    }

    private function createExportProfile(array $data): ExportProfileModel
    {
        if (\is_string($data['allowedExportTypes'] ?? null)) {
            $data['allowedExportTypes'] = json_decode($data['allowedExportTypes'], true, flags: \JSON_THROW_ON_ERROR);
        }

        $data['formatting'] = ExportFormatting::normalize($data['formatting'] ?? null);
        $exportProfile = new ExportProfileModel($data);

        $jsonColumns = ['fields', 'filters', 'statuses'];
        foreach ($jsonColumns as $column) {
            $value = $exportProfile->{$column};
            if (\is_string($value) && '' !== $value && '*' !== $value) {
                $exportProfile->{$column} = json_decode($value, true);
            }
        }

        return $exportProfile;
    }
}
