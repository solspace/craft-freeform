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

use Carbon\Carbon;
use CraftCms\Cms\Element\Queries\Contracts\ElementQueryInterface;
use CraftCms\Cms\Support\Facades\Elements;
use CraftCms\Cms\Support\Query as SoftQuery;
use CraftCms\Cms\View\TemplateMode;
use CraftCms\Cms\View\TemplateResolver;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Solspace\Freeform\Bundles\Integrations\Providers\FormIntegrationsProvider;
use Solspace\Freeform\Elements\Db\SubmissionQuery;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\Forms\AfterSubmitAttemptEvent;
use Solspace\Freeform\Events\Forms\AfterSubmitEvent as FormAfterSubmitEvent;
use Solspace\Freeform\Events\Forms\StoreSubmissionEvent;
use Solspace\Freeform\Events\Forms\SubmitEvent as FormSubmitEvent;
use Solspace\Freeform\Events\Submissions\AfterDeleteEvent;
use Solspace\Freeform\Events\Submissions\AfterSubmitEvent as SubmissionAfterSubmitEvent;
use Solspace\Freeform\Events\Submissions\BeforeDeleteEvent;
use Solspace\Freeform\Events\Submissions\BeforeSubmitEvent as SubmissionBeforeSubmitEvent;
use Solspace\Freeform\Events\Submissions\RenderSubmissionFieldEvent;
use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Fields\Interfaces\FileUploadInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\AI\Fields\AiField;
use Solspace\Freeform\Integrations\Single\FormMonitor\Providers\FormMonitorProvider;
use Solspace\Freeform\Jobs\FreeformQueueHandler;
use Solspace\Freeform\Jobs\ProcessSpamValidationJob;
use Solspace\Freeform\Jobs\ProcessSubmissionJob;
use Solspace\Freeform\Library\Activity\ActivityContext;
use Solspace\Freeform\Library\Activity\ActivityDiagnostics;
use Solspace\Freeform\Library\AI\AiFieldFailures;
use Solspace\Freeform\Library\Database\SubmissionHandlerInterface;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\FileUploadPreviewHelper;
use Solspace\Freeform\Library\Helpers\SitesHelper;
use Solspace\Freeform\Library\Integrations\Types\SpamBlocking\AsyncSpamBlockingIntegrationInterface;
use Solspace\Freeform\Records\Form\FormSiteRecord;
use Solspace\Freeform\Records\FormRecord;
use Twig\Markup;

use function CraftCms\Cms\craftAuth;
use function CraftCms\Cms\template;

class SubmissionsService extends BaseService implements SubmissionHandlerInterface
{
    /**
     * @deprecated 6.0.0 Listen for {@see SubmissionBeforeSubmitEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_BEFORE_SUBMIT = 'beforeSubmit';

    /**
     * @deprecated 6.0.0 Listen for {@see SubmissionAfterSubmitEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_AFTER_SUBMIT = 'afterSubmit';

    /**
     * @deprecated 6.0.0 Listen for {@see BeforeDeleteEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_BEFORE_DELETE = 'beforeDelete';

    /**
     * @deprecated 6.0.0 Listen for {@see AfterDeleteEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_AFTER_DELETE = 'afterDelete';
    public const EVENT_POST_PROCESS = 'postProcess';

    /**
     * @deprecated 6.0.0 Listen for {@see RenderSubmissionFieldEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_RENDER_FIELD = 'render-field';

    private const DEFAULT_FIELD_TEMPLATE = 'freeform/submissions/fields/_default';

    /** @var Submission[] */
    private static array $submissionCache = [];
    private static array $submissionTokenCache = [];

    /** @var array<string, array> */
    private static array $submissionCountByFormCache = [];
    private static ?array $savedSubmissionCountByFormCache = null;

    public function getSubmissionById(?int $id): ?Submission
    {
        if (null === $id) {
            return null;
        }

        if (!isset(self::$submissionCache[$id])) {
            self::$submissionCache[$id] = Submission::find()
                ->id($id)
                ->isHidden(null)
                ->one()
            ;
        }

        return self::$submissionCache[$id];
    }

    public function getSubmissionByToken(string $token): ?Submission
    {
        if (!isset(self::$submissionTokenCache[$token])) {
            self::$submissionTokenCache[$token] = Submission::find()->token($token)->one();
        }

        return self::$submissionTokenCache[$token];
    }

    public function getSubmission(int|string|Submission $identificator): ?Submission
    {
        if ($identificator instanceof Submission) {
            return $identificator;
        }

        if (is_numeric($identificator)) {
            return $this->getSubmissionById($identificator);
        }

        return $this->getSubmissionByToken($identificator);
    }

    public function getSubmissionCount(?array $formIds = null, ?array $statusIds = null, bool $isSpam = false): int
    {
        return $this->getSubmissionCountInRange($formIds, $statusIds, $isSpam);
    }

    public function getSubmissionCountInRange(?array $formIds = null, ?array $statusIds = null, bool $isSpam = false, ?\DateTimeInterface $rangeStart = null, ?\DateTimeInterface $rangeEnd = null): int
    {
        $isSitesEnabled = $this->getSettingsService()->isSitesEnabled();
        if ($isSitesEnabled) {
            $siteId = SitesHelper::getCurrentCpPageSiteId();
            $availableFormIds = DB::table(FormSiteRecord::TABLE)
                ->where('siteId', $siteId)
                ->pluck('formId')
                ->all()
            ;

            if ($formIds) {
                $formIds = array_intersect($formIds, $availableFormIds);
            } else {
                $formIds = $availableFormIds;
            }
        }

        $query = DB::table(Submission::TABLE_STD.' as submissions')
            ->join('elements as elements', 'elements.id', '=', 'submissions.id')
            ->whereNull('elements.dateDeleted')
            ->where('submissions.isSpam', $isSpam)
        ;

        if (null !== $formIds) {
            $query->whereIn('submissions.formId', $formIds);
        }
        if (null !== $statusIds) {
            $query->whereIn('submissions.statusId', $statusIds);
        }
        if ($rangeStart) {
            $query->where('elements.dateCreated', '>=', SoftQuery::prepareDateForDb($rangeStart));
        }
        if ($rangeEnd) {
            $query->where('elements.dateCreated', '<', SoftQuery::prepareDateForDb($rangeEnd));
        }

        return (int) $query->count('submissions.id');
    }

    /**
     * Returns submission count by form ID.
     */
    public function getSubmissionCountByForm(bool $isSpam = false, ?Carbon $rangeStart = null, ?Carbon $rangeEnd = null): array
    {
        // Memoize the range values - these are called once per form while building the form list
        // Each call queries the entire submissions table
        $isCacheable = null === $rangeStart && null === $rangeEnd;

        $cacheKey = $isSpam ? 'spam' : 'regular';

        if ($isCacheable && isset(self::$submissionCountByFormCache[$cacheKey])) {
            return self::$submissionCountByFormCache[$cacheKey];
        }

        $isSpamFolderEnabled = $this->getSettingsService()->isSpamFolderEnabled();
        if ($isSpam && !$isSpamFolderEnabled) {
            $counts = DB::table(FormRecord::TABLE_STD)
                ->pluck('spamBlockCount', 'id')
                ->all()
            ;

            if ($isCacheable) {
                self::$submissionCountByFormCache[$cacheKey] = $counts;
            }

            return $counts;
        }

        $query = DB::table(Submission::TABLE_STD.' as submissions')
            ->select('submissions.formId')
            ->selectRaw('COUNT(*) as submission_count')
            ->join('elements as elements', 'elements.id', '=', 'submissions.id')
            ->where('submissions.isSpam', $isSpam)
            ->where('submissions.isHidden', false)
            ->whereNull('elements.dateDeleted')
            ->groupBy('submissions.formId')
        ;

        if ($rangeStart) {
            $query->where('submissions.dateCreated', '>=', SoftQuery::prepareDateForDb($rangeStart));
        }

        if ($rangeEnd) {
            $query->where('submissions.dateCreated', '<=', SoftQuery::prepareDateForDb($rangeEnd));
        }

        $counts = $query->pluck('submission_count', 'formId')->all();

        if ($isCacheable) {
            self::$submissionCountByFormCache[$cacheKey] = $counts;
        }

        return $counts;
    }

    public function getSavedSubmissionCountByForm(): array
    {
        if (null !== self::$savedSubmissionCountByFormCache) {
            return self::$savedSubmissionCountByFormCache;
        }

        return self::$savedSubmissionCountByFormCache = DB::table('freeform_saved_forms')
            ->select('formId')
            ->selectRaw('COUNT(*) as saved_count')
            ->groupBy('formId')
            ->pluck('saved_count', 'formId')
            ->all()
        ;
    }

    public function handleSubmission(Form $form): void
    {
        $submission = $form->getSubmission();

        $event = new FormSubmitEvent($form);

        try {
            app(FreeformDispatcher::class)->dispatch($event);

            if (!$event->isValid || !empty($form->getActions())) {
                return;
            }

            $storeSubmissionEvent = app(FreeformDispatcher::class)->dispatch(
                new StoreSubmissionEvent($form, $submission)
            );

            $isStoreData = $form->getSettings()->getGeneral()->storeData;

            if ($isStoreData && $storeSubmissionEvent->isValid && $form->hasOptInPermission()) {
                $this->storeSubmission($form, $submission);
            }

            $errors = $submission->errors();
            if ($errors->isNotEmpty()) {
                $form->addErrors($errors->keys());
            }

            $this->markFormAsSubmitted($form);

            if ($this->shouldDeferPostProcessForAsyncSpam($form)) {
                // No stored row: run AI spam inline, then post-process only if clean.
                if (!$submission->id) {
                    $this->runAsyncSpamValidation($form);
                    if (!$form->isMarkedAsSpam()) {
                        $form->markAsyncSpamValidated();
                        $this->postProcessSubmission($form, $submission);
                    }
                }
            // Stored row: ProcessSpamValidationJob runs AI then post-process (or marks spam).
            } else {
                $this->postProcessSubmission($form, $submission);
            }

            app(FreeformDispatcher::class)->dispatch(new FormAfterSubmitEvent($form));
        } finally {
            app(FreeformDispatcher::class)->dispatch(new AfterSubmitAttemptEvent($form));
        }
    }

    /**
     * Whether outbound post-processing must wait for async spam (e.g. AI Spam Analysis).
     */
    public function shouldDeferPostProcessForAsyncSpam(Form $form): bool
    {
        $integrationsProvider = app(FormIntegrationsProvider::class);
        if (!$integrationsProvider->shouldDeferPostProcessForAsyncSpam($form)) {
            return false;
        }

        $formMonitorProvider = app(FormMonitorProvider::class);
        if ($formMonitorProvider->isRequestFromFormMonitor($form)) {
            return false;
        }

        $settings = $this->getSettingsService();
        if ($settings->isBypassSpamCheckOnLoggedInUsers() && craftAuth()->id()) {
            return false;
        }

        return true;
    }

    /**
     * Whether a queued async spam validation job is still waiting for this submission.
     */
    public function hasPendingAsyncSpamValidation(Submission $submission): bool
    {
        if (!$submission->id) {
            return false;
        }

        $connection = config('queue.default');
        $queue = config("queue.connections.{$connection}", []);
        if ('database' === ($queue['driver'] ?? null)) {
            $db = DB::connection($queue['connection'] ?? null);
            $table = $queue['table'] ?? 'jobs';
            if ($db->getSchemaBuilder()->hasTable($table)) {
                $jobs = $db->table($table)
                    ->whereNull('reserved_at')
                    ->where('payload', 'like', '%ProcessSpamValidationJob%')
                    ->select('payload')
                    ->cursor()
                ;
                foreach ($jobs as $job) {
                    $payload = json_decode($job->payload, true);
                    $data = $payload['data'] ?? [];
                    if (ProcessSpamValidationJob::class === ($data['commandName'] ?? null)
                        && self::isSpamJobForSubmission($data['command'] ?? null, $submission->id)) {
                        return true;
                    }
                }
            }
        }

        if (!Schema::hasTable('queue') || !Schema::hasColumn('queue', 'job')) {
            return false;
        }

        $jobs = DB::table('queue')->where('fail', false)->whereNull('dateReserved')->select('job')->cursor();
        foreach ($jobs as $job) {
            $payload = $job->job;
            if (\is_resource($payload)) {
                $payload = stream_get_contents($payload);
                if (\is_string($payload) && str_starts_with($payload, 'x')) {
                    $hex = substr($payload, 1);
                    if (0 === \strlen($hex) % 2 && ctype_xdigit($hex)) {
                        $payload = hex2bin($hex);
                    }
                }
            }
            if (self::isSpamJobForSubmission($payload, $submission->id)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Run enabled async spam integrations against the current form/submission values.
     */
    public function runAsyncSpamValidation(Form $form, bool $displayErrors = false): void
    {
        $integrationsProvider = app(FormIntegrationsProvider::class);
        $integrations = $integrationsProvider->getForForm(
            $form,
            AsyncSpamBlockingIntegrationInterface::class,
            true,
        );

        foreach ($integrations as $integration) {
            $integration->validate($form, $displayErrors);
        }
    }

    /**
     * Stores the submitted fields to database.
     */
    public function storeSubmission(Form $form, Submission $submission): bool
    {
        $beforeSubmitEvent = app(FreeformDispatcher::class)->dispatch(
            new SubmissionBeforeSubmitEvent($form, $submission)
        );

        if (!$beforeSubmitEvent->isValid) {
            return false;
        }

        $updateSearchIndex = $this->getSettingsService()->isUpdateSearchIndexes();

        try {
            $saved = Elements::saveElement($submission, true, true, $updateSearchIndex);
        } catch (\Throwable $exception) {
            $this->recordStorageFailure($form, $submission, ActivityContext::exceptionReason($exception, ActivityContext::SUBMISSION_SAVE_EXCEPTION), $exception);

            throw $exception;
        }
        if ($saved) {
            $this->clearSubmissionCountCache();
            app(FreeformDispatcher::class)->dispatch(new SubmissionAfterSubmitEvent($form, $submission));

            return true;
        }

        $this->recordStorageFailure($form, $submission, ActivityContext::SUBMISSION_SAVE_REJECTED);

        return false;
    }

    public function postProcessSubmission(Form $form, Submission $submission): void
    {
        if ($submission->isSpam || $form->isMarkedAsSpam()) {
            return;
        }

        $monitor = app(FormMonitorProvider::class);
        if ($this->getSettingsService()->isQueueEnabled() && !$monitor->isRequestFromFormMonitor($form)) {
            app(FreeformQueueHandler::class)->queueJob(new ProcessSubmissionJob([
                'formId' => $form->getId(),
                'submissionId' => $submission->id,
                'siteId' => $submission->siteId ?? $form->getSiteId(),
                'disabled' => $form->isDisabled()->getSettings(),
                'postedData' => $submission->id ? [] : $submission->getFormFieldValues(),
                'submissionMetadata' => $submission->id ? [] : [
                    'uid' => $submission->uid,
                    'title' => $submission->title,
                    'ip' => $submission->ip,
                    'userId' => $submission->userId,
                    'statusId' => $submission->statusId,
                    'dateCreated' => $submission->dateCreated?->format(\DateTimeInterface::ATOM),
                ],
            ]));

            return;
        }

        app(SubmissionProcessingService::class)->process($form, $submission);
    }

    public function delete(ElementQueryInterface $query, bool $bypassPermissionCheck = false, bool $hardDelete = false): bool
    {
        return $this->deleteSubmissions($query, $bypassPermissionCheck, $hardDelete, false);
    }

    public function deleteWithUndo(ElementQueryInterface $query): bool
    {
        return $this->deleteSubmissions($query, false, false, true);
    }

    /**
     * Gets all submission data by their ID's
     * And returns it as an associative array.
     */
    public function getAsArray(array $submissionIds): array
    {
        $formIds = DB::table(Submission::TABLE_STD)
            ->whereIn('id', $submissionIds)
            ->distinct()
            ->pluck('formId')
            ->all()
        ;

        $query = DB::table(Submission::TABLE_STD.' as s')
            ->select('s.*')
            ->whereIn('s.id', $submissionIds)
        ;

        $forms = Freeform::getInstance()->forms->getResolvedForms(['id' => $formIds]);
        foreach ($forms as $form) {
            $alias = 'fc'.$form->getId();
            $fieldsArray = [];
            foreach ($form->getLayout()->getFields()->getStorableFields() as $field) {
                $fieldsArray[] = $field;
            }
            $fields = array_map(
                static fn (FieldInterface $field) => $alias.'.'.Submission::getFieldColumnName($field).' as '.$field->getHandle(),
                $fieldsArray
            );

            $query->addSelect($fields);
            $query->leftJoin(Submission::getContentTableNameStd($form).' as '.$alias, $alias.'.id', '=', 's.id');
        }

        return array_map(static fn ($row) => (array) $row, $query->get()->all());
    }

    public function wasFormFlashSubmitted(Form $form): bool
    {
        // Laravel session.
        if (!session()->isStarted()) {
            return false;
        }

        $submittedForm = session()->get(Form::SUBMISSION_FLASH_KEY);

        return $form->getId() === (int) $submittedForm;
    }

    /**
     * @deprecated use `formsService->getAllowedWriteFormIds()` instead
     */
    public function getAllowedWriteFormIds(): array
    {
        return $this->getFormsService()->getAllowedWriteFormIds();
    }

    /**
     * @deprecated use `formsService->getAllowedReadFormIds()` instead
     */
    public function getAllowedReadFormIds(): array
    {
        return $this->getFormsService()->getAllowedReadFormIds();
    }

    public function renderSubmissionField(
        FieldInterface $field,
        Submission $submission,
    ): Markup {
        $event = app(FreeformDispatcher::class)->dispatch(
            new RenderSubmissionFieldEvent($field, $submission)
        );

        if ($event->getOutput()) {
            return $event->getOutput();
        }

        $templatePath = 'freeform/submissions/fields/'.$field->getType();
        $hasTemplate = app(TemplateResolver::class)
            ->exists($templatePath, TemplateMode::Cp)
        ;

        $output = template($hasTemplate ? $templatePath : self::DEFAULT_FIELD_TEMPLATE, [
            'field' => $field,
            'submission' => $submission,
            'aiFailure' => $field instanceof AiField && '' === trim((string) $submission->{$field->getHandle()}?->getValue())
                ? AiFieldFailures::message($submission->id, $field->getId())
                : null,
            'uploadPreviews' => $field instanceof FileUploadInterface
                ? FileUploadPreviewHelper::getPreviews($submission->{$field->getHandle()}->getValue())
                : [],
        ], TemplateMode::Cp);

        return new Markup($output, 'UTF-8');
    }

    public function countPurgeableSubmissions(?array $formIds = null): int
    {
        $query = $this->getPurgeQuery(null, $formIds, true);

        return (int) $query?->skipContent(true)->count();
    }

    /**
     * Removes submissions older than the specified age, or of any age when explicitly requested.
     *
     * @return array [submissions purged, assets purged]
     */
    public function purgeSubmissions(?int $age = null, ?array $formIds = null, bool $all = false): array
    {
        $query = $this->getPurgeQuery($age, $formIds, $all);
        if (!$query) {
            return [0, 0];
        }

        $deletedSubmissions = 0;
        $deletedAssets = 0;

        foreach ($query->batch() as $results) {
            $assetIds = [];

            /** @var Submission $submission */
            foreach ($results as $submission) {
                $assetIds = array_merge($assetIds, $this->extractAssetsIds($submission));

                Elements::deleteElement($submission, true);
                ++$deletedSubmissions;
            }

            $assetIds = array_unique($assetIds);
            foreach ($assetIds as $assetId) {
                if (\is_int($assetId)) {
                    Elements::deleteElementById($assetId, hardDelete: true);
                    ++$deletedAssets;
                }
            }
        }

        return [$deletedSubmissions, $deletedAssets];
    }

    protected function getFindQuery(): SubmissionQuery
    {
        return Submission::find();
    }

    protected function findSubmissions(): Builder
    {
        return DB::table(Submission::TABLE_STD.' as submissions')
            ->join('elements as elements', 'elements.id', '=', 'submissions.id')
            ->where('submissions.isSpam', false)
            ->whereNull('elements.dateDeleted')
        ;
    }

    private static function isSpamJobForSubmission(mixed $payload, int $submissionId): bool
    {
        $jobClass = ProcessSpamValidationJob::class;
        $jobPrefix = 'O:'.\strlen($jobClass).':"'.$jobClass.'":';
        if (!\is_string($payload) || !str_starts_with($payload, $jobPrefix)) {
            return false;
        }

        // Inspect stored properties without constructing a queued class.
        try {
            $job = @unserialize($payload, ['allowed_classes' => false]);
        } catch (\Throwable) {
            return false;
        }

        return $job instanceof \__PHP_Incomplete_Class && $submissionId === (((array) $job)['submissionId'] ?? null);
    }

    private function getPurgeQuery(?int $age, ?array $formIds, bool $all): ?SubmissionQuery
    {
        if (!$this instanceof SpamSubmissionsService && !Freeform::getInstance()->isPro()) {
            return null;
        }

        if (!$all && (null === $age || $age <= 0)) {
            return null;
        }

        $query = $this->getFindQuery()->trashed(null);
        if ($all) {
            $query->site('*')->unique()->status(null);
        } else {
            $date = new \DateTime("-{$age} days");
            $date->setTimezone(new \DateTimeZone('UTC'));
            $query->where(Submission::TABLE_STD.'.dateCreated', '<', SoftQuery::prepareDateForDb($date));
        }

        if (null !== $formIds) {
            $formIds = array_map('intval', $formIds);
            $formIds = array_unique($formIds);
            $formIds = array_filter($formIds);

            if (!$formIds) {
                return null;
            }

            $query->formId(array_values($formIds));
        }

        return $query;
    }

    private function deleteSubmissions(ElementQueryInterface $query, bool $bypassPermissionCheck, bool $hardDelete, bool $recordUndo): bool
    {
        $allowedFormIds = $this->getFormsService()->getAllowedWriteFormIds();
        if (!$query->count()) {
            return false;
        }

        $deleted = 0;
        $undoItems = [];
        $undo = $recordUndo ? Freeform::getInstance()->submissionUndo : null;

        try {
            DB::transaction(static function () use (
                $query,
                $bypassPermissionCheck,
                $allowedFormIds,
                $hardDelete,
                $undo,
                &$deleted,
                &$undoItems,
            ): void {
                foreach ($query->batch() as $submissions) {
                    foreach ($submissions as $submission) {
                        if (!$bypassPermissionCheck && !\in_array($submission->formId, $allowedFormIds, false)) {
                            continue;
                        }

                        $submission->enableDeletingByToken();

                        $deleteEvent = app(FreeformDispatcher::class)->dispatch(
                            new BeforeDeleteEvent($submission)
                        );

                        if ($deleteEvent->isValid) {
                            $canUndo = $undo && !$submission->trashed;
                            $isSuccessful = Elements::deleteElement($submission, $hardDelete);

                            if ($isSuccessful) {
                                ++$deleted;
                                if ($canUndo) {
                                    $undoItems[] = $undo->snapshot($submission, 'delete');
                                }
                            }

                            app(FreeformDispatcher::class)->dispatch(new AfterDeleteEvent($submission));
                        }
                    }
                }
            });
        } catch (\Exception $e) {
            throw $e;
        }

        if ($deleted > 0) {
            $this->clearSubmissionCountCache();
            $undo?->recordBatch($undoItems);
        }

        return $deleted > 0;
    }

    private function recordStorageFailure(Form $form, Submission $submission, int $reason, ?\Throwable $exception = null): void
    {
        try {
            $metadata = ['reasonCode' => $reason, 'errorCount' => \count($submission->errors()->all())];
            if ($exception) {
                $metadata['diagnostics'] = ActivityDiagnostics::fromException($exception);
            }
            Freeform::getInstance()->activity->record('error', $form->getId(), $submission->id, $metadata);
        } catch (\Throwable) {
            // Optional diagnostics must preserve the original save result or exception.
        }
    }

    private function clearSubmissionCountCache(): void
    {
        self::$submissionCountByFormCache = [];
        self::$savedSubmissionCountByFormCache = null;
    }

    // Add a session flash variable that the form has been submitted.
    private function markFormAsSubmitted(Form $form): void
    {
        session()->flash(Form::SUBMISSION_FLASH_KEY, $form->getId());
    }

    private function extractAssetsIds(Submission $submission): array
    {
        $assetIds = [];
        $uploadFields = $submission->getForm()->getLayout()->getFields(FileUploadInterface::class);

        foreach ($uploadFields as $field) {
            $value = $submission->getFormFieldValue($field);
            $assetIds = array_merge($assetIds, $value ?? []);
        }

        return $assetIds;
    }
}
