<?php

namespace Solspace\Freeform\controllers\api;

use craft\web\View;
use Solspace\Freeform\Bundles\Form\Limiting\LimitedUsers\LimitedUserChecker;
use Solspace\Freeform\Bundles\Persistence\Duplication\FormDuplicator;
use Solspace\Freeform\Bundles\Transformers\Builder\Form\BuilderDataProvider;
use Solspace\Freeform\Bundles\Transformers\Builder\Form\FormTransformer;
use Solspace\Freeform\controllers\BaseCpApiController;
use Solspace\Freeform\Events\Forms\PersistFormEvent;
use Solspace\Freeform\Fields\Implementations\Pro\BuilderTemplateField;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\AI\ReferenceFile;
use Solspace\Freeform\Library\Exceptions\FreeformException;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Helpers\PreviewAssetHelper;
use Solspace\Freeform\Library\Helpers\PreviewState;
use Solspace\Freeform\Library\Helpers\SitesHelper;
use Solspace\Freeform\Records\FormRecord;
use Solspace\Freeform\Services\FormMergeService;
use Solspace\Freeform\Services\FormPreviewService;
use Solspace\Freeform\Services\FormStatsService;
use Solspace\Freeform\Services\FormTrashService;
use Solspace\Freeform\Services\FormWizardService;
use Solspace\Freeform\Services\QueuedFormGenerationService;
use yii\base\Event;
use yii\web\BadRequestHttpException;
use yii\web\ConflictHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;
use yii\web\UploadedFile;

class FormsController extends BaseCpApiController
{
    public const EVENT_UPSERT_FORM = 'upsert-form';
    public const EVENT_CREATE_FORM = 'create-form';
    public const EVENT_UPDATE_FORM = 'update-form';

    public const EVENT_AFTER_SAVE_FORM = 'after-save-form';

    public function __construct(
        $id,
        $module,
        $config,
        private FormTransformer $formTransformer,
        private FormDuplicator $formDuplicator,
        private LimitedUserChecker $limitedUserChecker,
    ) {
        parent::__construct($id, $module, $config);
    }

    public function actionBuilder(int $id): Response
    {
        $this->requireCpRequest();
        $this->requireFormPermission($id, Freeform::PERMISSION_FORMS_ACCESS);

        $form = $this->getFormsService()->getFormById($id);
        if (!$form) {
            throw new NotFoundHttpException("Form with ID {$id} not found");
        }

        $this->response->getHeaders()->set('Cache-Control', 'no-store, private');

        return $this->asSerializedJson(\Craft::$container->get(BuilderDataProvider::class)->getData($form));
    }

    public function actionStarters(int $id): Response
    {
        $this->requireCpRequest();
        $this->requireFormPermission($id);

        $form = $this->getFormsService()->getFormById($id);
        if (!$form || $form->getDateArchived()) {
            throw new NotFoundHttpException('Form not found');
        }

        $this->response->getHeaders()->set('Cache-Control', 'no-store, private');

        $options = \Craft::$container->get(FormWizardService::class)->options();

        return $this->asJson(['presets' => $options['presets']]);
    }

    public function actionBuilderTemplatePreview(int $id): Response
    {
        $this->requirePostRequest();
        $this->requireCpRequest();
        $this->requireFormPermission($id);

        $form = $this->getFormsService()->getFormById($id, SitesHelper::getCurrentCpPageSiteHandle());
        if (!$form || $form->getDateArchived()) {
            throw new NotFoundHttpException('Form not found');
        }

        $template = $this->request->getBodyParam('template');
        $settings = Freeform::getInstance()->settings->getSettingsModel();
        $fieldUid = $this->request->getBodyParam('fieldUid');
        $field = \is_string($fieldUid) ? $form->getLayout()->getField($fieldUid) : null;
        if (!\is_string($template) || !\array_key_exists($template, $settings->getBuilderTemplateDetails())) {
            if ($field instanceof BuilderTemplateField && $field->getTemplate() === $template) {
                $this->response->getHeaders()->set('Cache-Control', 'no-store, private');

                return $this->asJson(['html' => '', 'errorCode' => 'missing-template']);
            }

            throw new BadRequestHttpException('Choose a valid Builder Template.');
        }

        $directory = trim((string) $settings->builderTemplateDirectory, '/');
        $fields = $form->getLayout()->getFields();

        try {
            $html = \Craft::$app->view->renderTemplate($directory.'/'.$template, [
                'form' => $form,
                'field' => $field,
                'fields' => $fields->getStorableFields(),
                'allFields' => $fields,
            ], View::TEMPLATE_MODE_SITE);
            if (\strlen($html) > 1_000_000) {
                throw new \RuntimeException('Builder Template preview is too large.');
            }
            $result = ['html' => $html];
        } catch (\Throwable $exception) {
            \Craft::warning('Builder Template preview failed: '.$exception->getMessage(), __METHOD__);
            $result = ['html' => '', 'error' => 'Template preview unavailable. Check the Twig file or try again.'];
        }

        $this->response->getHeaders()->set('Cache-Control', 'no-store, private');

        return $this->asJson($result);
    }

    public function actionStats(int $id): Response
    {
        $this->requireCpRequest();
        $this->requireFormPermission($id);
        if (!$this->getFormsService()->getFormById($id)) {
            throw new NotFoundHttpException("Form with ID {$id} not found");
        }

        $this->response->getHeaders()->set('Cache-Control', 'no-store, private');

        $days = (int) $this->request->getQueryParam('days', 90);

        return $this->asJson(\Craft::$container->get(FormStatsService::class)->getStats($id, $days));
    }

    public function actionCreationAvailability(): Response
    {
        $this->requireCpRequest();
        PermissionHelper::requirePermission(Freeform::PERMISSION_FORMS_CREATE);

        // Match the persistence limit, including forms on other sites or hidden by permissions.
        $limitReached = Freeform::getInstance()->edition()->is(Freeform::EDITION_EXPRESS)
            && FormRecord::find()->exists();

        $this->response->getHeaders()->set('Cache-Control', 'no-store, private');

        return $this->asJson(['canCreate' => !$limitReached]);
    }

    public function actionPreviewTemplates(int $id): Response
    {
        $this->requireCpRequest();
        $this->requirePreviewPermission($id);
        $form = $this->getFormsService()->getFormById($id, SitesHelper::getCurrentCpPageSiteHandle());
        if (!$form || $form->getDateArchived()) {
            throw new NotFoundHttpException('Form not found');
        }

        $this->response->getHeaders()->set('Cache-Control', 'no-store, private');

        return $this->asJson(\Craft::$container->get(FormPreviewService::class)->getSampleTemplateOptions());
    }

    public function actionPreview(int $id): Response
    {
        $this->requirePostRequest();
        $this->requireCpRequest();
        $this->requirePreviewPermission($id);

        $form = $this->getFormsService()->getFormById($id, SitesHelper::getCurrentCpPageSiteHandle());
        if (!$form || $form->getDateArchived()) {
            throw new NotFoundHttpException('Form not found');
        }

        try {
            $values = PreviewState::validateValues($this->request->getBodyParam('values', []));
            $data = \Craft::$container->get(FormPreviewService::class)->render(
                $form,
                (int) $this->request->getBodyParam('page', 0),
                $values,
                true === $this->request->getBodyParam('advance', false),
                $this->request->getBodyParam('templateOverride'),
            );
        } catch (\InvalidArgumentException $exception) {
            throw new BadRequestHttpException($exception->getMessage());
        }

        $this->response->getHeaders()->set('Cache-Control', 'no-store, private');

        return $this->asJson($data);
    }

    public function actionClone(int $id): Response
    {
        $this->requireFormPermission($id);

        if (Freeform::getInstance()->edition()->isBelow(Freeform::EDITION_LITE)) {
            throw new ForbiddenHttpException('User is not permitted to perform this action');
        }

        if (!$this->formDuplicator->clone($id)) {
            throw new FreeformException('Could not duplicate form');
        }

        $this->response->statusCode = 204;
        $this->response->format = Response::FORMAT_RAW;
        $this->response->content = '';

        return $this->response;
    }

    public function actionArchive(int $id): Response
    {
        $freeform = Freeform::getInstance();
        $this->requireFormPermission($id);

        if ($freeform->edition()->isBelow(Freeform::EDITION_LITE)) {
            throw new ForbiddenHttpException('User is not permitted to perform this action');
        }

        $form = $this->getFormsService()->getFormById($id);
        if (!$form) {
            throw new NotFoundHttpException("Form with ID {$id} not found");
        }

        $dateArchived = ($form->getDateArchived()) ? null : (new \DateTime())->format('Y-m-d');

        \Craft::$app->db->createCommand()
            ->update(
                FormRecord::TABLE,
                ['dateArchived' => $dateArchived],
                ['id' => $id]
            )
            ->execute()
        ;

        if ($freeform->isPro()) {
            $freeform->formGroups->deleteById($id);
        }

        $this->response->statusCode = 204;
        $this->response->format = Response::FORMAT_RAW;
        $this->response->content = '';

        return $this->response;
    }

    public function actionSort(): Response
    {
        $this->requireFormPermission();

        $data = json_decode($this->request->getRawBody());
        $orderedFormIds = $data->orderedFormIds ?? [];

        $order = 0;
        foreach ($orderedFormIds as $id) {
            \Craft::$app->db->createCommand()
                ->update(
                    FormRecord::TABLE,
                    ['order' => $order++],
                    ['id' => $id]
                )
                ->execute()
            ;
        }

        $this->response->statusCode = 204;
        $this->response->format = Response::FORMAT_RAW;
        $this->response->content = '';

        return $this->response;
    }

    public function actionDelete(): Response
    {
        $this->requireCpRequest();
        $this->requireFormPermission(permission: Freeform::PERMISSION_FORMS_DELETE);

        $this->requirePostRequest();
        $id = (int) \Craft::$app->request->post('id');
        if (!$id) {
            throw new NotFoundHttpException('No form ID provided');
        }

        $this->requireFormPermission($id);
        $this->requireFormPermission($id, Freeform::PERMISSION_FORMS_DELETE);

        try {
            (new FormTrashService())->moveToTrash($id);
        } catch (\DomainException $exception) {
            throw new ConflictHttpException($exception->getMessage());
        }

        return $this->asEmptyResponse(204);
    }

    public function actionTrash(): Response
    {
        $this->requireCpRequest();
        PermissionHelper::requirePermission(Freeform::PERMISSION_FORMS_ACCESS);
        PermissionHelper::requirePermission(Freeform::PERMISSION_FORMS_DELETE);
        $this->response->getHeaders()->set('Cache-Control', 'no-store, private');
        $trash = new FormTrashService();

        if ($this->request->getIsGet()) {
            $formatter = \Craft::$app->getFormatter();
            $forms = $trash->listForms();
            foreach ($forms as &$form) {
                $form['id'] = (int) $form['id'];
                $form['trashedDate'] = $formatter->asDate($form['dateTrashed'], 'php:Y-m-d');
                $form['dateTrashed'] = $formatter->asDate($form['dateTrashed'], 'medium');
                $form['trashedFromMerge'] = (bool) $form['trashedFromMerge'];
            }

            return $this->asJson($forms);
        }

        $this->requirePostRequest();
        $action = $this->request->getBodyParam('trashAction');
        $id = $this->request->getBodyParam('trashedForm');
        if (!\in_array($action, ['restore', 'purge'], true) || !\is_scalar($id) || !ctype_digit((string) $id)) {
            throw new BadRequestHttpException();
        }

        try {
            $trash->change((int) $id, 'purge' === $action);
        } catch (\DomainException $exception) {
            throw new ConflictHttpException($exception->getMessage());
        }

        return $this->asEmptyResponse(204);
    }

    public function actionAiOptions(): Response
    {
        $this->requireCpRequest();
        PermissionHelper::requirePermission(Freeform::PERMISSION_FORMS_CREATE);
        PermissionHelper::requirePermission(Freeform::PERMISSION_INTEGRATIONS_ACCESS);
        $options = $this->getIntegrationsService()->getEnabledAiIntegrationOptions();
        $this->response->getHeaders()->set('Cache-Control', 'no-store, private');

        return $this->asJson($options);
    }

    public function actionGenerateFromAi(): Response
    {
        $this->requirePostRequest();
        $this->requireCpRequest();
        PermissionHelper::requirePermission(Freeform::PERMISSION_FORMS_CREATE);
        PermissionHelper::requirePermission(Freeform::PERMISSION_INTEGRATIONS_ACCESS);

        if (Freeform::getInstance()->edition()->isBelow(Freeform::EDITION_LITE)) {
            throw new ForbiddenHttpException('User is not permitted to perform this action');
        }

        $body = $this->request->getBodyParams();
        if (!\is_array($body)) {
            throw new BadRequestHttpException('Invalid form generation request.');
        }
        $uploads = UploadedFile::getInstancesByName('references');
        if (!$body && str_starts_with($this->request->getContentType() ?? '', 'multipart/form-data')) {
            throw new BadRequestHttpException(Freeform::t('A reference file could not be uploaded. Check the server upload limits and try again.'));
        }
        $prompt = isset($body['prompt']) && \is_string($body['prompt']) ? trim($body['prompt']) : '';
        $name = isset($body['name']) && \is_string($body['name']) ? trim($body['name']) : null;
        $integrationUid = isset($body['integrationUid']) && \is_string($body['integrationUid']) ? trim($body['integrationUid']) : '';

        if ('' === $prompt && !$uploads) {
            throw new BadRequestHttpException(Freeform::t('Prompt is required.'));
        }
        if ('' === $integrationUid) {
            throw new BadRequestHttpException(Freeform::t('AI integration is required.'));
        }

        try {
            $expectedCount = filter_var($body['referenceFileCount'] ?? \count($uploads), \FILTER_VALIDATE_INT);
            if (false === $expectedCount || $expectedCount !== \count($uploads)) {
                throw new \InvalidArgumentException(Freeform::t('A reference file could not be uploaded. Check the server upload limits and try again.'));
            }
            $files = ReferenceFile::fromUploads($uploads);
            if (isset($body['requestId'])) {
                $requestId = $body['requestId'];
                if (!\is_string($requestId) || !preg_match('/^[a-f0-9]{32}$/D', $requestId)) {
                    throw new BadRequestHttpException('Invalid generation request identifier.');
                }
                $state = \Craft::$container->get(QueuedFormGenerationService::class)->start(
                    (int) \Craft::$app->getUser()->getId(),
                    $requestId,
                    $prompt,
                    $name ?: null,
                    $integrationUid,
                    $files,
                );
                $this->response->statusCode = 202;
                $this->response->getHeaders()->set('Cache-Control', 'no-store, private');

                return $this->asJson($state);
            }
            $form = Freeform::getInstance()->formGeneration->generate($prompt, $name ?: null, $integrationUid, referenceFiles: $files);
            $afterEvent = new PersistFormEvent((object) ['form' => (object) []], $form->getId());
            $afterEvent->setForm($form);
            Event::trigger(self::class, self::EVENT_AFTER_SAVE_FORM, $afterEvent);

            $this->response->statusCode = 201;

            return $this->asJson(Freeform::getInstance()->formGeneration->transformForm($form));
        } catch (\InvalidArgumentException $e) {
            throw new BadRequestHttpException($e->getMessage());
        } catch (\RuntimeException $e) {
            throw new BadRequestHttpException($e->getMessage());
        }
    }

    public function actionAiGenerationStatus(string $requestId): Response
    {
        return $this->generationStatus($requestId, false);
    }

    public function actionAiGenerationProgress(string $requestId): Response
    {
        $this->requirePostRequest();

        return $this->generationStatus($requestId, true);
    }

    protected function get(): array
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_FORMS_ACCESS);

        $sites = SitesHelper::getCurrentCpPageSiteHandle();

        return $this->formTransformer->transformList(
            array_values(
                $this->getFormsService()->getAllForms(sites: $sites)
            )
        );
    }

    protected function getOne($id): array|object|null
    {
        $this->requireFormPermission($id, Freeform::PERMISSION_FORMS_ACCESS);

        $form = $this->getFormsService()->getFormById($id);
        if (!$form) {
            throw new NotFoundHttpException("Form with ID {$id} not found");
        }

        return $this->formTransformer->transform($form);
    }

    protected function post(int|string|null $id = null): array|object|null
    {
        $this->requireFormPermission($id);

        $data = json_decode($this->request->getRawBody(), false);

        $general = $data?->form?->settings?->general ?? null;
        if (\is_object($general)) {
            $existingSettings = is_numeric($id) ? $this->getFormsService()->getFormById((int) $id)?->getSettings()->getGeneral() : null;
            foreach (['previewCssUrls', 'previewJsUrls'] as $key) {
                $existing = $existingSettings?->{$key} ?? '';
                $value = $general->{$key} ?? $existing;
                if (!PermissionHelper::isAdmin() && $value !== $existing) {
                    throw new ForbiddenHttpException('Only a Craft administrator can change preview asset URLs');
                }

                try {
                    if (!\is_string($value)) {
                        throw new \InvalidArgumentException('Enter asset URLs as text, one per line.');
                    }
                    PreviewAssetHelper::parse($value);
                } catch (\InvalidArgumentException $exception) {
                    $this->response->statusCode = 400;

                    return ['errors' => ['form' => ['general' => [$key => [$exception->getMessage()]]]]];
                }
                $general->{$key} = $value;
            }
        }

        // Enabling the embed creates a public URL. Form editors can continue
        // editing an enabled form, but only a Craft admin may change this flag.
        if (!PermissionHelper::isAdmin()) {
            $general = $data?->form?->settings?->general;
            if (!\is_object($general)) {
                throw new BadRequestHttpException('Form settings are required');
            }

            $existing = false;
            if (is_numeric($id)) {
                $existing = $this->getFormsService()->getFormById((int) $id)?->getSettings()->getGeneral()->allowHtmlEmbeds ?? false;
            }

            if (isset($general->allowHtmlEmbeds) && $general->allowHtmlEmbeds !== $existing) {
                throw new ForbiddenHttpException('Only a Craft administrator can change HTML embed access');
            }

            $general->allowHtmlEmbeds = $existing;
        }

        $lock = FormMergeService::layoutLock((int) $id);
        $mutex = \Craft::$app->getMutex();
        if (!$mutex->acquire($lock, 0)) {
            throw new ConflictHttpException(Freeform::t('This form is being updated. Try saving again.'));
        }

        try {
            $event = new PersistFormEvent($data, $id);
            $this->trigger(self::EVENT_UPDATE_FORM, $event);
            if (!$event->hasErrors()) {
                $this->trigger(self::EVENT_UPSERT_FORM, $event);
            }
            if (!$event->hasErrors()) {
                $this->trigger(self::EVENT_AFTER_SAVE_FORM, $event);
            }
        } finally {
            $mutex->release($lock);
        }

        $this->response->statusCode = $event->getStatus() ?? 204;

        return $event->getResponseData();
    }

    private function generationStatus(string $requestId, bool $advance): Response
    {
        $this->requireCpRequest();
        PermissionHelper::requirePermission(Freeform::PERMISSION_FORMS_CREATE);
        PermissionHelper::requirePermission(Freeform::PERMISSION_INTEGRATIONS_ACCESS);
        if (Freeform::getInstance()->edition()->isBelow(Freeform::EDITION_LITE)) {
            throw new ForbiddenHttpException('User is not permitted to perform this action');
        }

        try {
            $service = \Craft::$container->get(QueuedFormGenerationService::class);
            $userId = (int) \Craft::$app->getUser()->getId();
            $state = $advance ? $service->progress($userId, $requestId) : $service->status($userId, $requestId);
        } catch (\OutOfBoundsException) {
            throw new NotFoundHttpException('Generation not found.');
        }
        $this->response->getHeaders()->set('Cache-Control', 'no-store, private');

        return $this->asJson($state);
    }

    private function requirePreviewPermission(int $id): void
    {
        if (!$this->limitedUserChecker->can('preview.tab')) {
            throw new ForbiddenHttpException('User is not permitted to preview forms');
        }

        $this->requireFormPermission($id);
    }

    private function requireFormPermission(?int $id = null, string $permission = Freeform::PERMISSION_FORMS_MANAGE): void
    {
        $nestedPermission = PermissionHelper::prepareNestedPermission($permission, $id ?? 0);

        $canManageAll = PermissionHelper::checkPermission($permission);
        $canManageCurrent = PermissionHelper::checkPermission($nestedPermission);

        if (!$canManageAll && !$canManageCurrent) {
            throw new ForbiddenHttpException('User is not permitted to perform this action');
        }
    }
}
