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
use craft\db\Query;
use craft\db\Table;
use craft\elements\db\ElementQueryInterface;
use craft\helpers\Db;
use craft\helpers\Session;
use craft\records\Element;
use Solspace\Freeform\Bundles\Integrations\Providers\FormIntegrationsProvider;
use Solspace\Freeform\Elements\Db\SubmissionQuery;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\Forms\StoreSubmissionEvent;
use Solspace\Freeform\Events\Forms\SubmitEvent as FormSubmitEvent;
use Solspace\Freeform\Events\Submissions\DeleteEvent;
use Solspace\Freeform\Events\Submissions\ProcessSubmissionEvent;
use Solspace\Freeform\Events\Submissions\RenderSubmissionFieldEvent;
use Solspace\Freeform\Events\Submissions\SubmitEvent;
use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Fields\Interfaces\FileUploadInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\AI\Fields\AiField;
use Solspace\Freeform\Integrations\Single\FormMonitor\Providers\FormMonitorProvider;
use Solspace\Freeform\Jobs\ProcessSpamValidationJob;
use Solspace\Freeform\Library\Activity\ActivityContext;
use Solspace\Freeform\Library\Activity\ActivityDiagnostics;
use Solspace\Freeform\Library\AI\AiFieldFailures;
use Solspace\Freeform\Library\Database\SubmissionHandlerInterface;
use Solspace\Freeform\Library\Helpers\FileUploadPreviewHelper;
use Solspace\Freeform\Library\Helpers\SitesHelper;
use Solspace\Freeform\Library\Integrations\Types\SpamBlocking\AsyncSpamBlockingIntegrationInterface;
use Solspace\Freeform\Records\Form\FormSiteRecord;
use Solspace\Freeform\Records\FormRecord;
use Solspace\Freeform\Records\SavedFormRecord;
use Twig\Markup;
use yii\base\Event;

class SubmissionsService extends BaseService implements SubmissionHandlerInterface
{
    public const EVENT_BEFORE_SUBMIT = 'beforeSubmit';
    public const EVENT_AFTER_SUBMIT = 'afterSubmit';
    public const EVENT_BEFORE_DELETE = 'beforeDelete';
    public const EVENT_AFTER_DELETE = 'afterDelete';
    public const EVENT_POST_PROCESS = 'postProcess';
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
            $availableFormIds = (new Query())
                ->select('formId')
                ->from(FormSiteRecord::TABLE)
                ->where(['siteId' => $siteId])
                ->column()
            ;

            if ($formIds) {
                $formIds = array_intersect($formIds, $availableFormIds);
            } else {
                $formIds = $availableFormIds;
            }
        }

        $submissions = Submission::TABLE;
        $query = (new Query())
            ->select(["COUNT({$submissions}.[[id]])"])
            ->from($submissions)
            ->filterWhere(
                [
                    "{$submissions}.[[formId]]" => $formIds,
                    "{$submissions}.[[statusId]]" => $statusIds,
                    "{$submissions}.[[isSpam]]" => $isSpam,
                ]
            )
        ;

        $elements = Table::ELEMENTS;
        $query->innerJoin(
            $elements,
            "{$elements}.[[id]] = {$submissions}.[[id]] AND {$elements}.[[dateDeleted]] IS NULL"
        );
        if ($rangeStart) {
            $query->andWhere(['>=', "{$elements}.[[dateCreated]]", Db::prepareDateForDb($rangeStart)]);
        }
        if ($rangeEnd) {
            $query->andWhere(['<', "{$elements}.[[dateCreated]]", Db::prepareDateForDb($rangeEnd)]);
        }

        return (int) $query->scalar();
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
            $counts = (new Query())
                ->select('spamBlockCount')
                ->from(FormRecord::TABLE)
                ->indexBy('id')
                ->column()
            ;

            if ($isCacheable) {
                self::$submissionCountByFormCache[$cacheKey] = $counts;
            }

            return $counts;
        }

        $submissions = Submission::TABLE;
        $query = (new Query())
            ->select(["COUNT({$submissions}.[[id]]) as [[submissionCount]]"])
            ->from($submissions)
            ->filterWhere(['isSpam' => $isSpam])
            ->andWhere(['isHidden' => false])
            ->groupBy("{$submissions}.[[formId]]")
            ->indexBy('formId')
        ;

        if ($rangeStart) {
            $query->andWhere(['>=', "{$submissions}.[[dateCreated]]", Db::prepareDateForDb($rangeStart)]);
        }

        if ($rangeEnd) {
            $query->andWhere(['<=', "{$submissions}.[[dateCreated]]", Db::prepareDateForDb($rangeEnd)]);
        }

        $elements = Element::tableName();
        $query->innerJoin(
            $elements,
            "{$elements}.[[id]] = {$submissions}.[[id]] AND {$elements}.[[dateDeleted]] IS NULL"
        );

        $counts = $query->column();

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

        return self::$savedSubmissionCountByFormCache = (new Query())
            ->select('COUNT(*)')
            ->from(SavedFormRecord::TABLE)
            ->groupBy('formId')
            ->indexBy('formId')
            ->column()
        ;
    }

    public function handleSubmission(Form $form): void
    {
        $submission = $form->getSubmission();

        $event = new FormSubmitEvent($form);

        try {
            Event::trigger(Form::class, Form::EVENT_SUBMIT, $event);

            if (!$event->isValid || !empty($form->getActions())) {
                return;
            }

            $storeSubmissionEvent = new StoreSubmissionEvent($form, $submission);
            Event::trigger(Form::class, Form::EVENT_ON_STORE_SUBMISSION, $storeSubmissionEvent);

            $isStoreData = $form->getSettings()->getGeneral()->storeData;

            if ($isStoreData && $storeSubmissionEvent->isValid && $form->hasOptInPermission()) {
                $this->storeSubmission($form, $submission);
            }

            if ($submission->hasErrors()) {
                $form->addErrors(array_keys($submission->getErrors()));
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

            Event::trigger(Form::class, Form::EVENT_AFTER_SUBMIT, $event);
        } finally {
            Event::trigger(Form::class, Form::EVENT_AFTER_SUBMIT_ATTEMPT, $event);
        }
    }

    /**
     * Whether outbound post-processing must wait for async spam (e.g. AI Spam Analysis).
     */
    public function shouldDeferPostProcessForAsyncSpam(Form $form): bool
    {
        $integrationsProvider = \Craft::$container->get(FormIntegrationsProvider::class);
        if (!$integrationsProvider->shouldDeferPostProcessForAsyncSpam($form)) {
            return false;
        }

        $formMonitorProvider = \Craft::$container->get(FormMonitorProvider::class);
        if ($formMonitorProvider->isRequestFromFormMonitor($form)) {
            return false;
        }

        $settings = $this->getSettingsService();
        if ($settings->isBypassSpamCheckOnLoggedInUsers() && \Craft::$app->getUser()->id) {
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

        $rows = (new Query())
            ->select(['job'])
            ->from(Table::QUEUE)
            ->where([
                'fail' => false,
                'dateReserved' => null,
            ])
            ->all()
        ;

        $jobClass = ProcessSpamValidationJob::class;
        $jobPrefix = 'O:'.\strlen($jobClass).':"'.$jobClass.'":';

        foreach ($rows as $row) {
            $payload = $row['job'];
            if (\is_resource($payload)) {
                $payload = stream_get_contents($payload);
                if (\is_string($payload) && str_starts_with($payload, 'x')) {
                    $hex = substr($payload, 1);
                    if (0 === \strlen($hex) % 2 && ctype_xdigit($hex)) {
                        $payload = hex2bin($hex);
                    }
                }
            }

            if (!\is_string($payload) || !str_starts_with($payload, $jobPrefix)) {
                continue;
            }

            try {
                $job = @unserialize($payload, ['allowed_classes' => false]);
            } catch (\Throwable) {
                continue;
            }

            if (!$job instanceof \__PHP_Incomplete_Class) {
                continue;
            }

            // Read the serialized job properties without constructing the queued class.
            $properties = (array) $job;
            if ($submission->id === ($properties['submissionId'] ?? null)) {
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
        $integrationsProvider = \Craft::$container->get(FormIntegrationsProvider::class);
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
        $beforeSubmitEvent = new SubmitEvent($form, $submission);
        $this->trigger(self::EVENT_BEFORE_SUBMIT, $beforeSubmitEvent);

        if (!$beforeSubmitEvent->isValid) {
            return false;
        }

        $updateSearchIndex = $this->getSettingsService()->isUpdateSearchIndexes();

        try {
            $saved = \Craft::$app->getElements()->saveElement($submission, true, true, $updateSearchIndex);
        } catch (\Throwable $exception) {
            $this->recordStorageFailure($form, $submission, ActivityContext::exceptionReason($exception, ActivityContext::SUBMISSION_SAVE_EXCEPTION), $exception);

            throw $exception;
        }
        if ($saved) {
            $this->clearSubmissionCountCache();
            $this->trigger(self::EVENT_AFTER_SUBMIT, new SubmitEvent($form, $submission));

            return true;
        }

        $this->recordStorageFailure($form, $submission, ActivityContext::SUBMISSION_SAVE_REJECTED);

        return false;
    }

    public function postProcessSubmission(Form $form, Submission $submission): void
    {
        $event = new ProcessSubmissionEvent($form, $submission);

        try {
            Event::trigger(Submission::class, Submission::EVENT_PROCESS_SUBMISSION, $event);
        } finally {
            // Capture the dependent notification IDs before a worker can reserve the AI job.
            $event->enqueueDeferredAiFields();
        }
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
        $formIds = (new Query())
            ->select(['formId'])
            ->distinct()
            ->from(Submission::TABLE)
            ->where(['in', 'id', $submissionIds])
            ->column()
        ;

        $query = (new Query())
            ->select('s.*')
            ->from(Submission::TABLE.' s')
            ->where(['in', 's.id', $submissionIds])
        ;

        $forms = Freeform::getInstance()->forms->getResolvedForms(['id' => $formIds]);
        foreach ($forms as $form) {
            $alias = 'fc'.$form->getId();
            $fieldsArray = [];
            foreach ($form->getLayout()->getFields()->getStorableFields() as $field) {
                $fieldsArray[] = $field;
            }
            $fields = array_map(
                static fn (FieldInterface $field) => $alias.'.[['.Submission::getFieldColumnName($field).']] as '.$field->getHandle(),
                $fieldsArray
            );

            $query->addSelect($fields);
            $query->leftJoin(
                Submission::getContentTableName($form).' '.$alias,
                "{$alias}.[[id]] = s.[[id]]"
            );
        }

        return $query->all();
    }

    public function wasFormFlashSubmitted(Form $form): bool
    {
        if (!Session::exists()) {
            return false;
        }

        $submittedForm = \Craft::$app->session->getFlash(Form::SUBMISSION_FLASH_KEY);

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
        $event = new RenderSubmissionFieldEvent($field, $submission);
        $this->trigger(self::EVENT_RENDER_FIELD, $event);

        if ($event->getOutput()) {
            return $event->getOutput();
        }

        $templatePath = 'freeform/submissions/fields/'.$field->getType();
        $hasTemplate = file_exists(\Craft::$app->view->resolveTemplate($templatePath));

        $output = \Craft::$app->view->renderTemplate(
            $hasTemplate ? $templatePath : self::DEFAULT_FIELD_TEMPLATE,
            [
                'field' => $field,
                'submission' => $submission,
                'aiFailure' => $field instanceof AiField && '' === trim((string) $submission->{$field->getHandle()}?->getValue())
                    ? AiFieldFailures::message($submission->id, $field->getId())
                    : null,
                'uploadPreviews' => $field instanceof FileUploadInterface
                    ? FileUploadPreviewHelper::getPreviews($submission->{$field->getHandle()}->getValue())
                    : [],
            ]
        );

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

                \Craft::$app->elements->deleteElement($submission, true);
                ++$deletedSubmissions;
            }

            $assetIds = array_unique($assetIds);
            foreach ($assetIds as $assetId) {
                if (\is_int($assetId)) {
                    \Craft::$app->elements->deleteElementById(
                        $assetId,
                        hardDelete: true,
                    );
                    ++$deletedAssets;
                }
            }
        }

        return [$deletedSubmissions, $deletedAssets];
    }

    /**
     * @return SubmissionQuery
     */
    protected function getFindQuery(): Query
    {
        return Submission::find();
    }

    protected function findSubmissions(): Query
    {
        $submissionTable = Submission::TABLE;
        $elementTable = Table::ELEMENTS;

        return (new Query())
            ->from($submissionTable)
            ->innerJoin($elementTable, "{$elementTable}.[[id]] = {$submissionTable}.[[id]]")
            ->where([
                'isSpam' => false,
                "{$elementTable}.[[dateDeleted]]" => null,
            ])
        ;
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
            $query->andWhere(
                Db::parseDateParam(
                    Db::rawTableShortName(Submission::TABLE.'.[[dateCreated]]'),
                    $date,
                    '<',
                )
            );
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

        $transaction = \Craft::$app->getDb()->beginTransaction();
        $deleted = 0;
        $undoItems = [];
        $undo = $recordUndo ? Freeform::getInstance()->submissionUndo : null;

        try {
            foreach ($query->batch() as $submissions) {
                foreach ($submissions as $submission) {
                    if (!$bypassPermissionCheck && !\in_array($submission->formId, $allowedFormIds, false)) {
                        continue;
                    }

                    $submission->enableDeletingByToken();

                    $deleteEvent = new DeleteEvent($submission);
                    $this->trigger(self::EVENT_BEFORE_DELETE, $deleteEvent);

                    if ($deleteEvent->isValid) {
                        $canUndo = $undo && !$submission->trashed;
                        $isSuccessful = \Craft::$app->elements->deleteElement($submission, $hardDelete);

                        if ($isSuccessful) {
                            ++$deleted;
                            if ($canUndo) {
                                $undoItems[] = $undo->snapshot($submission, 'delete');
                            }
                        }

                        $this->trigger(self::EVENT_AFTER_DELETE, new DeleteEvent($submission));
                    }
                }
            }

            $transaction?->commit();
        } catch (\Exception $e) {
            $transaction?->rollBack();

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
            $metadata = ['reasonCode' => $reason, 'errorCount' => \count($submission->getErrors())];
            if ($exception) {
                $metadata['diagnostics'] = ActivityDiagnostics::fromException($exception);
            }
            Freeform::getInstance()->get('activity')->record('error', $form->getId(), $submission->id, $metadata);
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
        \Craft::$app->session->setFlash(Form::SUBMISSION_FLASH_KEY, $form->getId());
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
