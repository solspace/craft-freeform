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

namespace Solspace\Freeform\controllers;

use craft\helpers\Cp;
use craft\models\Site;
use craft\records\Asset;
use Solspace\Freeform\Bundles\Export\Collections\FieldDescriptorCollection;
use Solspace\Freeform\Bundles\Export\Implementations\Csv\ExportCsv;
use Solspace\Freeform\Bundles\Export\Implementations\Csv\ExportRawCsv;
use Solspace\Freeform\Bundles\Export\Objects\FieldDescriptor;
use Solspace\Freeform\Elements\Db\SubmissionQuery;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\Assets\RegisterEvent;
use Solspace\Freeform\Events\Submissions\UpdateEvent;
use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Fields\Implementations\FileUploadField;
use Solspace\Freeform\Fields\Implementations\Pro\RepeaterField;
use Solspace\Freeform\Fields\Implementations\Pro\TableField;
use Solspace\Freeform\Fields\Interfaces\FileUploadInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Form\Layout\Page;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\AI\Fields\AiField;
use Solspace\Freeform\Library\Activity\ActivityPresentation;
use Solspace\Freeform\Library\Activity\ActivityQuery;
use Solspace\Freeform\Library\DataObjects\SpamReason;
use Solspace\Freeform\Library\Exceptions\FieldExceptions\FileUploadException;
use Solspace\Freeform\Library\Exceptions\FreeformException;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Records\SubmissionNoteRecord;
use Solspace\Freeform\Records\UnfinalizedFileRecord;
use Solspace\Freeform\Resources\Bundles\ExportButtonBundle;
use Solspace\Freeform\Resources\Bundles\SubmissionEditBundle;
use Solspace\Freeform\Resources\Bundles\SubmissionIndexBundle;
use Solspace\Freeform\Services\ActivityService;
use Solspace\Freeform\Services\SubmissionReplyService;
use Solspace\Freeform\Services\SubmissionUndoService;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\HttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

class SubmissionsController extends BaseController
{
    public const EVENT_BEFORE_UPDATE = 'beforeUpdate';
    public const EVENT_AFTER_UPDATE = 'afterUpdate';

    public const TEMPLATE_BASE_PATH = 'freeform/submissions';
    public const EVENT_REGISTER_INDEX_ASSETS = 'registerIndexAssets';
    public const EVENT_REGISTER_EDIT_ASSETS = 'registerEditAssets';

    public function actionIndex(?string $formHandle = null): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_SUBMISSIONS_ACCESS);

        \Craft::$app->view->registerAssetBundle(SubmissionIndexBundle::class);
        \Craft::$app->view->registerJsVar('freeformSubmissionStatuses', array_values($this->getStatusesService()->getAllStatuses()));
        \Craft::$app->view->registerJsVar('freeformSubmissionUndoHistory', $this->getSubmissionUndoService()->getHistory());
        \Craft::$app->view->registerTranslations('freeform', [
            'Change status',
            'Undo',
            'Nothing to undo',
            'Undo status change',
            'Undo spam approval',
            'Undo deletion',
            'Returns submissions to Spam. Sent notifications and completed integrations are not reversed.',
            'Action undone.',
            'Spam approval undone. Sent notifications and completed integrations are not reversed.',
            'Could not undo this action. Please try again.',
            'Action undone, but the list could not be refreshed. Reload the page to see the latest submissions.',
            'Status updated.',
            'Could not update status.',
            'Status updated, but the list could not be refreshed. Reload the page to see the latest submissions.',
            'Submission approved.',
            'Submission deleted.',
            'Could not approve submission.',
            'Could not delete submission.',
            'Submission updated, but the list could not be refreshed. Reload the page to see the latest submissions.',
            'Select a recipient or enter an email address.',
            'Unable to send notifications. Please try again.',
            'Unable to load notification recipients. Please try again.',
            'Notifications sent successfully.',
        ]);

        $registerAssetsEvent = new RegisterEvent(\Craft::$app->view);
        $this->trigger(self::EVENT_REGISTER_INDEX_ASSETS, $registerAssetsEvent);

        if (PermissionHelper::checkPermission(Freeform::PERMISSION_ACCESS_QUICK_EXPORT)) {
            $view = \Craft::$app->getView();
            $view->registerTranslations('freeform', [
                'Quick Export',
            ]);
            \Craft::$app->view->registerAssetBundle(ExportButtonBundle::class);
        }

        $forms = $this->getFormsService()->getAllForms();

        return $this->renderTemplate(
            $this->getTemplateBasePath(),
            [
                'forms' => $forms,
                'statuses' => $this->getStatusesService()->getAllStatuses(),
                'formHandle' => $formHandle,
                'spamReasons' => SpamReason::getReasons(),
            ]
        );
    }

    public function actionExport(): void
    {
        $this->requirePostRequest();
        PermissionHelper::requirePermission(Freeform::PERMISSION_ACCESS_QUICK_EXPORT);
        $exportProfilesService = $this->getExportProfileService();

        $query = $this->getExportQuery();
        $submission = $exportProfilesService->getSubmissionForExport($query);
        $form = $submission->getForm();

        $this->checkPermissions($form);

        $fieldDescriptors = (new FieldDescriptorCollection())
            ->add(new FieldDescriptor('id', Freeform::t('ID')))
            ->add(new FieldDescriptor('title', \Craft::t('app', 'Title')))
            ->add(new FieldDescriptor('ip', Freeform::t('IP Address')))
            ->add(new FieldDescriptor('dateCreated', \Craft::t('app', 'Date Created')))
            ->add(new FieldDescriptor('status', \Craft::t('app', 'Status')))
            ->add(new FieldDescriptor('userId', \Craft::t('app', 'Author')))
            ->add(new FieldDescriptor('sourceUrl', Freeform::t('Source URL')))
        ;

        foreach ($submission->getFieldCollection() as $field) {
            $fieldDescriptors->add(new FieldDescriptor($field->getId(), $field->getLabel()));
        }

        $exportType = \Craft::$app->request->getBodyParam('exportType', ExportCsv::TYPE);
        if (!\in_array($exportType, [ExportCsv::TYPE, ExportRawCsv::TYPE], true)) {
            throw new BadRequestHttpException(Freeform::t('Select a valid CSV export type.'));
        }

        $exporter = $exportProfilesService->createExporter($exportType, $form, $query, $fieldDescriptors);

        $exportProfilesService->export($exporter, $form);
    }

    public function actionValidateExport(): Response
    {
        $this->requirePostRequest();
        PermissionHelper::requirePermission(Freeform::PERMISSION_ACCESS_QUICK_EXPORT);

        try {
            $submission = $this->getExportProfileService()->getSubmissionForExport($this->getExportQuery());
        } catch (BadRequestHttpException|FreeformException $exception) {
            return $this->asJson(['success' => false, 'message' => $exception->getMessage()]);
        }

        $this->checkPermissions($submission->getForm());

        return $this->asJson(['success' => true]);
    }

    public function actionDownloadUpload(int $id, int $fieldId, int $assetId): Response
    {
        $this->requireCpRequest();
        $this->requireLogin();
        PermissionHelper::requirePermission(Freeform::PERMISSION_SUBMISSIONS_ACCESS);

        $submission = $this->getSubmissionsService()->getSubmissionById($id);
        if (!$submission) {
            throw new NotFoundHttpException();
        }

        $user = \Craft::$app->getUser()->getIdentity();
        if (!$user || !$submission->canView($user) || !\in_array($submission->siteId, \Craft::$app->getSites()->getEditableSiteIds(), true)) {
            throw new ForbiddenHttpException();
        }

        $field = $submission->getFieldCollection()->get($fieldId);
        if (!$field instanceof FileUploadInterface || !\in_array($assetId, array_map('intval', (array) $field->getValue()), true)) {
            throw new NotFoundHttpException();
        }

        $asset = \Craft::$app->getAssets()->getAssetById($assetId);
        if (!$asset) {
            throw new NotFoundHttpException();
        }

        if (!$asset->canView($user)) {
            throw new ForbiddenHttpException();
        }

        $this->response->getHeaders()->set('Cache-Control', 'private, no-store');
        $this->response->getHeaders()->set('Pragma', 'no-cache');

        return $this->response->sendStreamAsFile($asset->getStream(), $asset->getFilename(), [
            'fileSize' => $asset->size,
            'mimeType' => $asset->getMimeType(),
        ]);
    }

    public function actionEdit(int $id): Response
    {
        $selectedSite = \Craft::$app->sites->getSiteByHandle(
            $this->request->getQueryParam('site') ?? ''
        ) ?? \Craft::$app->sites->getPrimarySite();
        \Craft::$app->sites->setCurrentSite($selectedSite);

        $submissionsService = $this->getSubmissionsService();
        $submission = $submissionsService->getSubmissionById($id);

        if (!$submission) {
            throw new HttpException(404, Freeform::t('Submission with ID {id} not found', ['id' => $id]));
        }

        return $this->renderSubmissionEditor($submission, $selectedSite);
    }

    public function actionSave()
    {
        $post = \Craft::$app->request->post();

        $submissionId = $post['submissionId'] ?? null;
        $model = $this->getSubmissionsService()->getSubmissionById($submissionId);

        if (!$model) {
            throw new FreeformException(Freeform::t('Submission not found'));
        }

        if (!PermissionHelper::checkPermission(Freeform::PERMISSION_SUBMISSIONS_MANAGE)) {
            PermissionHelper::requirePermission(
                PermissionHelper::prepareNestedPermission(
                    Freeform::PERMISSION_SUBMISSIONS_MANAGE,
                    $model->formId
                )
            );
        }

        $userId = \Craft::$app->request->post('author', $model->userId);
        if (\is_array($userId)) {
            $userId = reset($userId);
        }

        $title = \Craft::$app->request->post('title', $model->title);

        $model->title = $title;
        $model->userId = (int) $userId;
        $model->statusId = $post['statusId'];
        $repeaterErrors = [];
        $repeaterValues = [];
        $submissionFields = $model->getFieldCollection();
        $resolveConfirmationTarget = static function (string $uid) use ($submissionFields, $post): ?FieldInterface {
            $target = $submissionFields->get($uid);

            // Use the pending value without changing the submission before validation succeeds.
            return $target ? (clone $target)->setValue($post[$target->getHandle()] ?? null) : null;
        };
        foreach ($submissionFields->getList(RepeaterField::class) as $field) {
            $handle = $field->getHandle();
            $previous = $field->getValue();
            if (!\array_key_exists($handle, $post)) {
                $repeaterValues[$handle] = $previous;

                continue;
            }

            $field->acceptPost($post[$handle], $previous);
            $field->validateForSubmissionEdit($model->getForm(), $resolveConfirmationTarget);
            if ($field->hasErrors()) {
                $repeaterErrors[$handle] = $field->getErrors();
                $repeaterErrors += $field->getItemErrors();
            }
            $repeaterValues[$handle] = $field->getValue();
        }

        if ($repeaterErrors) {
            if (\Craft::$app->request->isAjax) {
                return $this->asJson(['success' => false, 'errors' => $repeaterErrors]);
            }

            $model->setFormFieldValues(array_diff_key($post, $repeaterValues), override: false);
            \Craft::$app->session->setError(Freeform::t('Review the highlighted fields before saving the submission.'));
            $site = ($model->siteId ? \Craft::$app->sites->getSiteById($model->siteId) : null)
                ?? \Craft::$app->sites->getCurrentSite();

            return $this->renderSubmissionEditor($model, $site);
        }

        $newRepeaterAssets = [];
        foreach ($model->getFieldCollection()->getList(RepeaterField::class) as $field) {
            try {
                $newRepeaterAssets = array_merge($newRepeaterAssets, Freeform::getInstance()->files->uploadRepeaterFiles($field, $model->getForm()));
            } catch (FileUploadException) {
                $errors = [$field->getHandle() => $field->getErrors()] + $field->getItemErrors();
                if ($this->request->isAjax) {
                    return $this->asJson(['success' => false, 'errors' => $errors]);
                }

                \Craft::$app->session->setError(Freeform::t('Review the highlighted fields before saving the submission.'));
                $site = ($model->siteId ? \Craft::$app->sites->getSiteById($model->siteId) : null)
                    ?? \Craft::$app->sites->getCurrentSite();

                return $this->renderSubmissionEditor($model, $site);
            }
            $repeaterValues[$field->getHandle()] = $field->getValue();
        }

        $this->removeStaleAssets($model, $post);
        $post = $this->uploadAndAddFiles($model->getForm(), $post);
        foreach ($model->getFieldCollection()->getList(AiField::class) as $field) {
            $post[$field->getHandle()] = $field->getValue();
        }
        $model->setFormFieldValues($repeaterValues + $post);

        $event = new UpdateEvent($model, $model->getForm());
        $this->trigger(self::EVENT_BEFORE_UPDATE, $event);

        if ($event->isValid && \Craft::$app->getElements()->saveElement($model)) {
            foreach (UnfinalizedFileRecord::findAll(['assetId' => $newRepeaterAssets]) as $record) {
                $record->delete();
            }

            // Update title for each site
            if ($model->getForm()->getSettings()->getGeneral()->translations) {
                $sites = \Craft::$app->sites->getAllSiteIds();
                foreach ($sites as $siteId) {
                    if ($siteId === \Craft::$app->sites->getCurrentSite()->id) {
                        continue;
                    }

                    $model->siteId = $siteId;
                    $model->title = $title;
                    \Craft::$app->elements->saveElement($model, true, false);
                }
            }

            $this->trigger(self::EVENT_AFTER_UPDATE, $event);

            // Return JSON response if the request is an AJAX request
            if (\Craft::$app->request->isAjax) {
                return $this->asJson(['success' => true]);
            }

            \Craft::$app->session->setSuccess(Freeform::t('Submission updated.'));
            \Craft::$app->session->setFlash(Freeform::t('Submission updated.'), true);

            return $this->redirectToPostedUrl($model);
        }

        // Return JSON response if the request is an AJAX request
        if (\Craft::$app->request->isAjax) {
            return $this->asJson(['success' => false]);
        }

        \Craft::$app->session->setError(Freeform::t('Submission could not be updated.'));

        // Send the event back to the template
        \Craft::$app->urlManager->setRouteParams(
            [
                'submission' => $model,
                'errors' => $model->getErrors(),
            ]
        );
    }

    public function actionSetStatus(): Response
    {
        $this->requireCpRequest();
        $this->requirePostRequest();
        $this->requireAcceptsJson();

        $submissionId = filter_var($this->request->getRequiredBodyParam('submissionId'), \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $statusId = filter_var($this->request->getRequiredBodyParam('statusId'), \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (false === $submissionId || false === $statusId) {
            throw new BadRequestHttpException('Invalid submission or status ID.');
        }

        $submission = $this->getSubmissionsService()->getSubmissionById($submissionId);
        if (!$submission || $submission->isHidden || $submission->trashed) {
            throw new HttpException(404, Freeform::t('Submission not found'));
        }

        if (!$submission->getIsEditable()) {
            throw new ForbiddenHttpException('User is not permitted to change this submission’s status.');
        }

        if (!$this->getStatusesService()->getStatusById($statusId)) {
            throw new BadRequestHttpException('Invalid status ID.');
        }

        if ($submission->statusId !== $statusId) {
            $previousStatusId = $submission->statusId;
            $submission->statusId = $statusId;
            if (!\Craft::$app->getElements()->saveElement($submission)) {
                $this->response->setStatusCode(422);

                return $this->asJson(['success' => false, 'message' => Freeform::t('Could not update status.')]);
            }
            $this->getSubmissionUndoService()->record($submission, 'status', $previousStatusId);
        }

        return $this->asJson(['success' => true, 'undoHistory' => $this->getSubmissionUndoService()->getHistory()]);
    }

    public function actionUndoHistory(): Response
    {
        $this->requireCpRequest();
        $this->requireAcceptsJson();

        return $this->asJson(['success' => true, 'undoHistory' => $this->getSubmissionUndoService()->getHistory()]);
    }

    public function actionUndo(): Response
    {
        $this->requireCpRequest();
        $this->requirePostRequest();
        $this->requireAcceptsJson();
        $token = $this->request->getRequiredBodyParam('token');
        if (!\is_string($token) || !preg_match('/^[a-f0-9]{32}$/D', $token)) {
            throw new BadRequestHttpException('Invalid undo token.');
        }
        $undo = $this->getSubmissionUndoService();

        try {
            $operation = $undo->undo($token);
        } catch (HttpException $exception) {
            $this->response->setStatusCode($exception->statusCode);

            return $this->asJson(['success' => false, 'message' => $exception->getMessage(), 'undoHistory' => $undo->getHistory()]);
        }

        return $this->asJson(['success' => true, 'operation' => $operation, 'undoHistory' => $undo->getHistory()]);
    }

    public function actionDelete(): Response
    {
        $this->requirePostRequest();

        $id = \Craft::$app->request->post('id');
        if (!$id) {
            $this->response->setStatusCode(400);

            return $this->asJson(['success' => false, 'message' => Freeform::t('Submission ID is missing.')]);
        }

        $submission = Submission::find()->id($id);
        if (!$submission->count()) {
            $this->response->setStatusCode(404);

            return $this->asJson(['success' => false, 'message' => Freeform::t('Submission with ID {id} not found', ['id' => $id])]);
        }

        if (!PermissionHelper::checkPermission(Freeform::PERMISSION_SUBMISSIONS_MANAGE)) {
            PermissionHelper::requirePermission(
                PermissionHelper::prepareNestedPermission(
                    Freeform::PERMISSION_SUBMISSIONS_MANAGE,
                    $submission->formId
                )
            );
        }

        $deleted = $this->getSubmissionsService()->delete($submission);
        if (!$deleted) {
            $this->response->setStatusCode(500);

            $this->asJson(['success' => false, 'message' => Freeform::t('Submission could not be deleted.')]);
        }

        $message = Freeform::t('Submission deleted.');

        \Craft::$app->session->setSuccess($message);

        return $this->asJson(['success' => true, 'message' => $message]);
    }

    protected function getSubmissionUndoService(): SubmissionUndoService
    {
        return Freeform::getInstance()->submissionUndo;
    }

    protected function getTemplateBasePath(): string
    {
        return self::TEMPLATE_BASE_PATH;
    }

    protected function getEditTemplateVariables(Submission $submission): array
    {
        return [];
    }

    private function renderSubmissionEditor(Submission $submission, Site $selectedSite): Response
    {
        $noteRecord = SubmissionNoteRecord::findOne(['submissionId' => $submission->id]);

        $title = $submission->title;

        if (!PermissionHelper::checkPermission(Freeform::PERMISSION_SUBMISSIONS_MANAGE)) {
            PermissionHelper::requirePermission(
                PermissionHelper::prepareNestedPermission(
                    Freeform::PERMISSION_SUBMISSIONS_MANAGE,
                    $submission->formId
                )
            );
        }

        $this->view->registerAssetBundle(SubmissionEditBundle::class);
        $this->view->registerTranslations(Freeform::TRANSLATION_CATEGORY, [
            'Are you sure you want to delete this?',
        ]);

        $registerAssetsEvent = new RegisterEvent(\Craft::$app->view);
        $this->trigger(self::EVENT_REGISTER_EDIT_ASSETS, $registerAssetsEvent);

        $layout = $submission->getForm()->getLayout();

        $statuses = [];
        $statusModelList = Freeform::getInstance()->statuses->getAllStatuses();
        foreach ($statusModelList as $statusId => $status) {
            $statuses[$statusId] = $status;
        }

        $tabs = array_reduce(
            array_map(
                static fn (Page $page) => [
                    'tabId' => 'page'.$page->getIndex(),
                    'selected' => 0 === $page->getIndex(),
                    'url' => '#tab-'.$page->getIndex(),
                    'label' => $page->getLabel(),
                ],
                $layout->getPages()->getIterator()->getArrayCopy()
            ),
            static function ($result, $item) {
                $result['page'.$item['tabId']] = $item;

                return $result;
            },
            []
        );

        $siteVariables = [
            'selectableSites' => $submission::isLocalized() ? Cp::siteMenuItems(selectedSite: $selectedSite) : [],
            'earthIcon' => Cp::earthIcon(),
        ];

        $variables = [
            'form' => $submission->getForm(),
            'submission' => $submission,
            'layout' => $layout,
            'title' => $title,
            'statuses' => $statuses,
            'note' => $noteRecord?->note,
            'continueEditingUrl' => 'freeform/submissions/{id}',
            'tabs' => $tabs,
            'sidebarHtml' => $submission->getSidebarHtml(true),
            'selectedSite' => $selectedSite,
            'submissionActivity' => $this->getSubmissionActivity($submission),
        ];

        $variables = array_merge($variables, $siteVariables, $this->getEditTemplateVariables($submission));

        $replies = new SubmissionReplyService();
        if ($replies->canView($submission)) {
            $canSend = $replies->canSend();
            $recipients = $canSend ? $replies->getRecipients($submission) : [];
            $insertableValues = $recipients ? $replies->getInsertableValues($submission) : [];
            $history = $replies->getHistory($submission->id);
            $responseSummary = $replies->getResponseSummary($history);
            $variables['submissionReplies'] = [
                'history' => $history,
                'senderProfileUrls' => $replies->getSenderProfileUrls($history),
                'responseSummary' => $responseSummary,
                'replyState' => $replies->getReplyState($submission, $responseSummary['sentCount'] > 0),
                'allowsReplyDismissal' => $replies->allowsReplyDismissal(),
                'expectsReplies' => $replies->expectsReplies(),
                'canSend' => $canSend,
                'recipients' => $recipients,
                'insertableValues' => $insertableValues,
                'messageDefaults' => $recipients ? $replies->getMessageDefaults($insertableValues, (string) $submission->title) : [],
                'sender' => $recipients ? $replies->getSender($submission) : null,
                'requestKey' => bin2hex(random_bytes(16)),
            ];
        }

        return $this->renderTemplate(
            $this->getTemplateBasePath().'/edit',
            $variables
        );
    }

    private function getSubmissionActivity(Submission $submission): ?array
    {
        if (!PermissionHelper::checkPermission(Freeform::PERMISSION_ACTIVITY_ACCESS)
            && !PermissionHelper::checkPermission(Freeform::PERMISSION_SETTINGS_ACCESS)) {
            return null;
        }

        try {
            $cutoff = ActivityService::cutoff($this->getSettingsService()->getSettingsModel());
            $rows = ActivityQuery::submissionTimeline($submission->formId, $submission->id, $cutoff);

            return ['events' => (new ActivityPresentation())->presentEvents($rows), 'unavailable' => false];
        } catch (\Throwable) {
            return ['events' => [], 'unavailable' => true];
        }
    }

    private function getExportQuery(): SubmissionQuery
    {
        $submissionIds = explode(',', \Craft::$app->request->post('submissionIds'));

        return Submission::find()->id($submissionIds);
    }

    private function checkPermissions(Form $form): void
    {
        $canManage = PermissionHelper::checkPermission(Freeform::PERMISSION_SUBMISSIONS_MANAGE);
        $canManageSpecific = PermissionHelper::checkPermission(
            PermissionHelper::prepareNestedPermission(
                Freeform::PERMISSION_SUBMISSIONS_MANAGE,
                $form->getId()
            )
        );

        $canRead = PermissionHelper::checkPermission(Freeform::PERMISSION_SUBMISSIONS_READ);
        $canReadSpecific = PermissionHelper::checkPermission(
            PermissionHelper::prepareNestedPermission(
                Freeform::PERMISSION_SUBMISSIONS_READ,
                $form->getId()
            )
        );

        if (!$canRead && !$canReadSpecific && !$canManage && !$canManageSpecific) {
            throw new ForbiddenHttpException('User is not permitted to perform this action');
        }
    }

    private function removeStaleAssets(Submission $submission, array $post = []): void
    {
        $fields = $submission->getForm()->getLayout()->getFields(FileUploadField::class);
        foreach ($fields as $field) {
            $handle = $field->getHandle();
            $oldIds = $submission->{$handle}->getValue() ?? [];
            if (!\is_array($oldIds)) {
                $oldIds = empty($oldIds) ? [] : [$oldIds];
            }

            $postedIds = $post[$handle] ?? [];

            $staleIds = array_diff($oldIds, $postedIds);

            foreach ($staleIds as $id) {
                try {
                    $asset = Asset::find()->where(['id' => $id])->one();
                    if ($asset) {
                        $asset->delete();
                    }
                } catch (\Exception $e) {
                }
            }
        }

        $tableFields = $submission->getForm()->getLayout()->getFields(TableField::class);
        foreach ($tableFields as $field) {
            if (!$field->hasFileUploadColumns()) {
                continue;
            }

            $handle = $field->getHandle();
            $oldValue = $submission->{$handle}->getValue() ?? [];
            $postedValue = $post[$handle] ?? [];

            $oldIds = $this->extractTableFileAssetIds($field, $oldValue);
            $postedIds = $this->extractTableFileAssetIds($field, $postedValue);

            $staleIds = array_diff($oldIds, $postedIds);
            foreach ($staleIds as $id) {
                try {
                    $asset = Asset::find()->where(['id' => $id])->one();
                    if ($asset) {
                        $asset->delete();
                    }
                } catch (\Exception) {
                }
            }
        }
    }

    private function uploadAndAddFiles(Form $form, array $post = []): array
    {
        $uploadFields = $form->getLayout()->getFields(FileUploadField::class);

        foreach ($uploadFields as $field) {
            $response = Freeform::getInstance()->files->uploadFile($field, $form);
            if ($response) {
                if ($response->getAssetIds()) {
                    $handle = $field->getHandle();
                    if (isset($post[$handle])) {
                        if (!\is_array($post[$handle])) {
                            $post[$handle] = [$post[$handle]];
                        }

                        $post[$handle] = array_merge($post[$handle], $response->getAssetIds());
                    } else {
                        $post[$handle] = $response->getAssetIds();
                    }

                    $assetIds = $post[$handle];
                    $records = UnfinalizedFileRecord::findAll(['assetId' => $assetIds]);
                    foreach ($records as $record) {
                        $record->delete();
                    }
                }
            }
        }

        $tableFields = $form->getLayout()->getFields(TableField::class);
        foreach ($tableFields as $tableField) {
            if (!$tableField->hasFileUploadColumns()) {
                continue;
            }

            $handle = $tableField->getHandle();
            if (!isset($_FILES[$handle])) {
                continue;
            }

            if (!isset($post[$handle]) || !\is_array($post[$handle])) {
                $post[$handle] = [];
            }

            $fileColumns = $this->getTableFileColumns($tableField);
            if (empty($fileColumns)) {
                continue;
            }

            $rows = $_FILES[$handle]['name'] ?? [];
            if (!\is_array($rows)) {
                continue;
            }

            foreach ($rows as $rowIndex => $rowData) {
                if (!\is_array($rowData)) {
                    continue;
                }

                foreach ($fileColumns as $columnIndex => $metadata) {
                    $uploadedFiles = Freeform::getInstance()->files->getTableCellUploadedFiles(
                        $handle,
                        (int) $rowIndex,
                        (int) $columnIndex
                    );
                    if (empty($uploadedFiles)) {
                        continue;
                    }

                    $assetIds = [];
                    foreach ($uploadedFiles as $uploadedFile) {
                        $response = Freeform::getInstance()->files->uploadTableCellFile(
                            $uploadedFile,
                            $form,
                            (int) $metadata['assetSourceId'],
                            $metadata['uploadLocation'] ?? null,
                            $tableField->allowsAdvancedUploadLocationTwig(),
                        );

                        if ($response->getAssetIds()) {
                            $assetIds = array_merge($assetIds, $response->getAssetIds());
                        }
                    }

                    if (empty($assetIds)) {
                        continue;
                    }

                    $existingValue = $post[$handle][$rowIndex][$columnIndex] ?? [];
                    if (!\is_array($existingValue)) {
                        $existingValue = empty($existingValue) ? [] : [$existingValue];
                    }

                    $post[$handle][$rowIndex][$columnIndex] = array_values(array_unique(array_merge($existingValue, $assetIds)));

                    $records = UnfinalizedFileRecord::findAll(['assetId' => $assetIds]);
                    foreach ($records as $record) {
                        $record->delete();
                    }
                }
            }
        }

        return $post;
    }

    private function getTableFileColumns(TableField $field): array
    {
        $columns = [];
        foreach ($field->getTableLayout() as $index => $column) {
            if (TableField::COLUMN_TYPE_FILE !== ($column->type ?? null)) {
                continue;
            }

            $metadata = \is_array($column->metadata ?? null) ? $column->metadata : [];
            $assetSourceId = (int) ($metadata['assetSourceId'] ?? 0);
            if ($assetSourceId < 1) {
                continue;
            }

            $columns[$index] = [
                'assetSourceId' => $assetSourceId,
                'uploadLocation' => $metadata['uploadLocation'] ?? null,
            ];
        }

        return $columns;
    }

    private function extractTableFileAssetIds(TableField $field, mixed $value): array
    {
        if (!\is_array($value) || !$field->hasFileUploadColumns()) {
            return [];
        }

        $fileColumnIndexes = [];
        foreach ($field->getTableLayout() as $index => $column) {
            if (TableField::COLUMN_TYPE_FILE === ($column->type ?? null)) {
                $fileColumnIndexes[] = $index;
            }
        }

        if (empty($fileColumnIndexes)) {
            return [];
        }

        $ids = [];
        foreach ($value as $row) {
            if (!\is_array($row)) {
                continue;
            }

            foreach ($fileColumnIndexes as $columnIndex) {
                $cellValue = $row[$columnIndex] ?? [];
                if (!\is_array($cellValue)) {
                    $cellValue = empty($cellValue) ? [] : [$cellValue];
                }

                foreach ($cellValue as $item) {
                    if (\is_scalar($item) && is_numeric((string) $item)) {
                        $id = (int) $item;
                        if ($id > 0) {
                            $ids[] = $id;
                        }
                    }
                }
            }
        }

        return array_values(array_unique($ids));
    }
}
