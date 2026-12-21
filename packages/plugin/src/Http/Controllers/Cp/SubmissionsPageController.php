<?php

namespace Solspace\Freeform\Http\Controllers\Cp;

use CraftCms\Cms\Cp\Icons;
use CraftCms\Cms\Cp\SiteSwitcher;
use CraftCms\Cms\Http\Requests\ElementIndexRequest;
use CraftCms\Cms\Http\Responses\CpScreenResponse;
use CraftCms\Cms\Http\ViewModels\ContentIndexViewModel;
use CraftCms\Cms\Support\Facades\Assets;
use CraftCms\Cms\Support\Facades\Elements;
use CraftCms\Cms\Support\Facades\HtmlStack;
use CraftCms\Cms\Support\Facades\I18N;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Support\Flash;
use CraftCms\Cms\Support\Url;
use CraftCms\Cms\View\Enums\Position;
use CraftCms\Cms\View\TemplateMode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Support\Header;
use Solspace\Freeform\Attributes\Integration\Type;
use Solspace\Freeform\Bundles\Export\Collections\FieldDescriptorCollection;
use Solspace\Freeform\Bundles\Export\Implementations\Csv\ExportCsv;
use Solspace\Freeform\Bundles\Export\Objects\FieldDescriptor;
use Solspace\Freeform\Elements\Db\SubmissionQuery;
use Solspace\Freeform\Elements\SpamSubmission;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\Assets\RegisterEditAssetsEvent;
use Solspace\Freeform\Events\Assets\RegisterIndexAssetsEvent;
use Solspace\Freeform\Events\Submissions\AfterUpdateEvent;
use Solspace\Freeform\Events\Submissions\BeforeUpdateEvent;
use Solspace\Freeform\Fields\FieldInterface;
use Solspace\Freeform\Fields\Implementations\Pro\RepeaterField;
use Solspace\Freeform\Fields\Interfaces\FileUploadInterface;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Form\Layout\Page;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\AuthorizesFreeformRequests;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Http\Controllers\Cp\Concerns\HandlesSubmissionEditUploads;
use Solspace\Freeform\Http\Controllers\Cp\Concerns\RendersCpTemplates;
use Solspace\Freeform\Integrations\AI\Fields\AiField;
use Solspace\Freeform\Integrations\SpamBlocking\IpAddresses\BlockIpAddresses;
use Solspace\Freeform\Library\Activity\ActivityPresentation;
use Solspace\Freeform\Library\Activity\ActivityQuery;
use Solspace\Freeform\Library\Cp\NativeClientScreen;
use Solspace\Freeform\Library\DataObjects\SpamReason;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Exceptions\FieldExceptions\FileUploadException;
use Solspace\Freeform\Library\Exceptions\FreeformException;
use Solspace\Freeform\Library\Helpers\JsonHelper;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Resources\Craft6CpLegacyAsset;
use Solspace\Freeform\Library\Resources\ExportButtonLegacyAsset;
use Solspace\Freeform\Library\Resources\SoftAssetRegistrar;
use Solspace\Freeform\Library\Resources\SubmissionEditLegacyAsset;
use Solspace\Freeform\Library\Resources\SubmissionIndexLegacyAsset;
use Solspace\Freeform\Models\IntegrationModel;
use Solspace\Freeform\Records\Form\FormIntegrationRecord;
use Solspace\Freeform\Records\SoftSubmissionNoteRecord;
use Solspace\Freeform\Records\SoftUnfinalizedFileRecord;
use Solspace\Freeform\Records\SubmissionNoteRecord;
use Solspace\Freeform\Records\SubmissionReplyRecord;
use Solspace\Freeform\Records\UnfinalizedFileRecord;
use Solspace\Freeform\Services\ActivityService;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\Integrations\IntegrationsService;
use Solspace\Freeform\Services\Pro\ExportProfilesService;
use Solspace\Freeform\Services\SpamSubmissionsService;
use Solspace\Freeform\Services\StatusesService;
use Solspace\Freeform\Services\SubmissionReplyService;
use Solspace\Freeform\Services\SubmissionsService;
use Solspace\Freeform\Services\SubmissionUndoService;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/*
 * Native Craft 6 CP: submissions + spam index/edit HTML and remaining mutations.
 *
 * Vue element-index mutations stay on {@see SubmissionsIndexMutationsController}.
 * Yii `controllers/SubmissionsController` + `SpamSubmissionsController` deleted when NativeCpRoutes on.
 */
use function CraftCms\Cms\currentUserElement;
use function CraftCms\Cms\template;

final class SubmissionsPageController
{
    use AuthorizesFreeformRequests;
    use HandlesSubmissionEditUploads;
    use ReadsRequestBody;
    use RendersCpTemplates;
    use RespondsWithSerializedJson;

    public const TEMPLATE_BASE_PATH = 'freeform/submissions';
    public const SPAM_TEMPLATE_BASE_PATH = 'freeform/spam';

    public function __construct(
        private readonly SubmissionsService $submissions,
        private readonly SpamSubmissionsService $spamSubmissions,
        private readonly FormsService $forms,
        private readonly StatusesService $statuses,
        private readonly SubmissionUndoService $undo,
        private readonly ExportProfilesService $exportProfiles,
        private readonly IntegrationsService $integrations,
    ) {}

    public function index(Request $request): HttpResponse
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_SUBMISSIONS_ACCESS);

        $native = NativeClientScreen::isEnabled();
        // Craft's native ElementIndex does not install HtmlStack assets on Inertia visits.
        // Load the document on entry so subsequent partial index updates have the assets.
        if ($native && $request->isMethod('GET') && $request->inertia()
            && 'cp/ElementIndex' !== $request->header(Header::PARTIAL_COMPONENT)) {
            return Inertia::location($request->fullUrl());
        }

        $formHandle = $request->route('formHandle');
        $spam = (bool) $request->route('spam', false);
        if (Submission::isLocalized()) {
            app(SiteSwitcher::class)->scopeToSite();
        }

        SoftAssetRegistrar::register(Craft6CpLegacyAsset::class, SubmissionIndexLegacyAsset::class);

        $statuses = $this->statuses->getAllStatuses();
        HtmlStack::jsWithVars(
            static fn ($statuses, $history) => "window.freeformSubmissionStatuses={$statuses};window.freeformSubmissionUndoHistory={$history};",
            [array_values($statuses), $this->undo->getHistory()],
            Position::Head,
            'freeform-submission-index-vars',
        );

        app(FreeformDispatcher::class)->dispatch(new RegisterIndexAssetsEvent(app(\CraftCms\Cms\View\HtmlStack::class)));

        if (PermissionHelper::checkPermission(Freeform::PERMISSION_ACCESS_QUICK_EXPORT)) {
            SoftAssetRegistrar::register(ExportButtonLegacyAsset::class);
        }

        if ($native) {
            $elementType = $spam ? SpamSubmission::class : Submission::class;
            $viewModel = new class($elementType, ElementIndexRequest::createFrom($request)) extends ContentIndexViewModel {
                protected function indexUrl(): ?string
                {
                    return $this->request->url();
                }
            };

            $toolbar = template('freeform/submissions/_native-toolbar', [
                'elementType' => $elementType,
                'statuses' => $statuses,
                'spamReasons' => SpamReason::getReasons(),
            ], TemplateMode::Cp);

            return Inertia::render('cp/ElementIndex', [$viewModel])
                ->with([
                    'indexUrl' => $request->url(),
                    'toolbarHtml' => $toolbar,
                    'bodyClass' => ['freeform-cp', 'freeform-element-index'],
                    'subnav' => $viewModel->sourceNavItems(),
                    'elementType' => $elementType,
                    'page' => $viewModel->page(),
                    'sourceKey' => $viewModel->source()['key'] ?? null,
                ])
                ->toResponse($request)
            ;
        }

        return $this->renderCpTemplate(
            $spam ? self::SPAM_TEMPLATE_BASE_PATH : self::TEMPLATE_BASE_PATH,
            [
                'forms' => $this->forms->getAllForms(),
                'statuses' => $statuses,
                'formHandle' => $formHandle,
                'spamReasons' => SpamReason::getReasons(),
            ]
        );
    }

    public function downloadUpload(int $id, int $fieldId, int $assetId): StreamedResponse
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_SUBMISSIONS_ACCESS);

        $submission = $this->submissions->getSubmissionById($id);
        if (!$submission) {
            throw new NotFoundHttpException();
        }

        $user = currentUserElement();
        if (!$user || !$submission->canView($user) || !Sites::getEditableSiteIds()->containsStrict($submission->siteId)) {
            throw new AccessDeniedHttpException();
        }

        $field = $submission->getFieldCollection()->get($fieldId);
        if (!$field instanceof FileUploadInterface || !\in_array($assetId, array_map('intval', (array) $field->getValue()), true)) {
            throw new NotFoundHttpException();
        }

        $asset = Assets::getAssetById($assetId);
        if (!$asset) {
            throw new NotFoundHttpException();
        }
        if (!$asset->canView($user)) {
            throw new AccessDeniedHttpException();
        }

        $stream = $asset->getStream();

        return response()->streamDownload(static function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, $asset->getFilename(), [
            'Cache-Control' => 'private, no-store',
            'Pragma' => 'no-cache',
            'Content-Type' => $asset->getMimeType() ?? 'application/octet-stream',
        ]);
    }

    public function edit(Request $request, int $id, bool $spam = false): CpScreenResponse|Response
    {
        $selectedSite = Sites::getSiteByHandle(
            (string) ($request->query('site') ?? '')
        ) ?? Sites::getPrimarySite();
        Sites::setCurrentSite($selectedSite);

        $submission = $this->service($spam)->getSubmissionById($id);
        if (!$submission) {
            throw new NotFoundHttpException(Freeform::t('Submission with ID {id} not found', ['id' => $id]));
        }

        $this->requireSubmissionManagePermission($submission);

        return $this->renderSubmissionEditor($submission, $spam);
    }

    public function save(Request $request): CpScreenResponse|JsonResponse|RedirectResponse|Response
    {
        $post = $this->bodyOrAll($request);

        $submissionId = $post['submissionId'] ?? null;
        $model = $this->submissions->getSubmissionById($submissionId);
        if (!$model) {
            throw new FreeformException(Freeform::t('Submission not found'));
        }

        $this->requireSubmissionManagePermission($model);

        $userId = $post['author'] ?? $model->userId;
        if (\is_array($userId)) {
            $userId = reset($userId);
        }

        $title = $post['title'] ?? $model->title;

        $model->title = $title;
        $model->userId = (int) $userId;
        $model->statusId = $post['statusId'];

        [$preservedValues, $errors, $uploadedAssets] = $this->prepareSubmissionValues($model, $post);
        if ($errors) {
            return $this->submissionValueErrors($request, $model, array_diff_key($post, $preservedValues), $errors);
        }

        $this->removeStaleAssets($model, $post);
        $post = $this->uploadAndAddFiles($model->getForm(), $post);
        $model->setFormFieldValues($preservedValues + $post);

        $event = new BeforeUpdateEvent($model, $model->getForm());
        app(FreeformDispatcher::class)->dispatch($event);

        if ($event->isValid && Elements::saveElement($model)) {
            $this->finalizeSubmissionUploads($uploadedAssets);

            if ($model->getForm()->getSettings()->getGeneral()->translations) {
                $sites = Sites::getAllSiteIds()->all();
                foreach ($sites as $siteId) {
                    if ($siteId === Sites::getCurrentSite()->id) {
                        continue;
                    }

                    $model->siteId = $siteId;
                    $model->title = $title;
                    Elements::saveElement($model, true, false);
                }
            }

            app(FreeformDispatcher::class)->dispatch(
                new AfterUpdateEvent($model, $model->getForm())
            );

            if ($request->ajax()) {
                return $this->jsonPayload(['success' => true]);
            }

            Flash::success(Freeform::t('Submission updated.'));
            session()->flash(Freeform::t('Submission updated.'), true);

            return $this->redirectAfterSave(
                $post['redirect'] ?? null,
                'freeform/submissions',
                ['id' => $model->id]
            );
        }

        if ($request->ajax()) {
            if ($request->hasHeader('X-Craft-Container-Id')) {
                return $this->jsonPayload([
                    'success' => false,
                    'message' => Freeform::t('Submission could not be updated.'),
                ], 422);
            }

            return $this->jsonPayload(['success' => false]);
        }

        Flash::error(Freeform::t('Submission could not be updated.'));

        return $this->edit($request, (int) $model->id);
    }

    public function delete(Request $request, bool $spam = false): JsonResponse
    {
        $post = $this->bodyOrAll($request);
        $id = $post['id'] ?? null;

        if ($spam) {
            $this->spamSubmissions->delete(SpamSubmission::find()->id($id));

            return $this->jsonPayload(['success' => true]);
        }

        if (!$id) {
            return $this->jsonPayload(['success' => false, 'message' => Freeform::t('Submission ID is missing.')], 400);
        }

        $query = Submission::find()->id($id);
        if (!$query->count()) {
            $idLabel = \is_array($id)
                ? implode(', ', array_map(static fn (mixed $value): string => \is_scalar($value) ? (string) $value : '', $id))
                : (\is_scalar($id) ? (string) $id : '');

            return $this->jsonPayload(
                ['success' => false, 'message' => Freeform::t('Submission with ID {id} not found', ['id' => $idLabel])],
                404
            );
        }

        $submission = $query->one();
        if ($submission) {
            $this->requireSubmissionManagePermission($submission);
        }

        $deleted = $this->submissions->delete($query);
        if (!$deleted) {
            return $this->jsonPayload(['success' => false, 'message' => Freeform::t('Submission could not be deleted.')], 500);
        }

        $message = Freeform::t('Submission deleted.');
        Flash::success($message);

        return $this->jsonPayload(['success' => true, 'message' => $message]);
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->exportQuery($request);
        $submission = $this->exportProfiles->getSubmissionForExport($query);
        $form = $submission->getForm();

        $this->checkExportPermissions($form);

        $fieldDescriptors = (new FieldDescriptorCollection())
            ->add(new FieldDescriptor('id', Freeform::t('ID')))
            ->add(new FieldDescriptor('title', \CraftCms\Cms\t('Title', [], 'app')))
            ->add(new FieldDescriptor('ip', Freeform::t('IP Address')))
            ->add(new FieldDescriptor('dateCreated', \CraftCms\Cms\t('Date Created', [], 'app')))
            ->add(new FieldDescriptor('status', \CraftCms\Cms\t('Status', [], 'app')))
            ->add(new FieldDescriptor('userId', \CraftCms\Cms\t('Author', [], 'app')))
            ->add(new FieldDescriptor('sourceUrl', Freeform::t('Source URL')))
        ;

        foreach ($submission->getFieldCollection() as $field) {
            $fieldDescriptors->add(new FieldDescriptor($field->getId(), $field->getLabel()));
        }

        $exporter = new ExportCsv($form, $query, $fieldDescriptors, $this->exportProfiles->getExportSettings());

        return $this->exportProfiles->export($exporter, $form);
    }

    public function validateExport(Request $request): JsonResponse
    {
        try {
            $submission = $this->exportProfiles->getSubmissionForExport($this->exportQuery($request));
        } catch (BadRequestHttpException|FreeformException $exception) {
            return $this->jsonPayload(['success' => false, 'message' => $exception->getMessage()]);
        }

        $this->checkExportPermissions($submission->getForm());

        return $this->jsonPayload(['success' => true]);
    }

    public function allow(Request $request): CpScreenResponse|JsonResponse|RedirectResponse|Response
    {
        $post = $this->bodyOrAll($request);
        $submissionId = $post['submissionId'] ?? null;

        /** @var null|SpamSubmission $model */
        $model = $this->spamSubmissions->getSubmissionById($submissionId);
        if (!$model) {
            throw new FreeformException(Freeform::t('Submission not found'));
        }

        $this->requireSubmissionManagePermission($model);

        $model->title = $post['title'] ?? $model->title;
        $model->statusId = $post['statusId'] ?? $model->statusId;
        [$preservedValues, $errors, $uploadedAssets] = $this->prepareSubmissionValues($model, $post);
        if ($errors) {
            return $this->submissionValueErrors($request, $model, array_diff_key($post, $preservedValues), $errors, spam: true);
        }
        $model->setFormFieldValues($preservedValues + $post);

        if ($this->spamSubmissions->allowSpamSubmission($model)) {
            $this->finalizeSubmissionUploads($uploadedAssets);

            if ($request->ajax()) {
                return $this->jsonPayload(['success' => true]);
            }

            Flash::success(Freeform::t('Submission updated.'));
            session()->flash(Freeform::t('Submission updated.'), true);

            return $this->redirectAfterSave(
                $post['redirect'] ?? null,
                'freeform/spam',
                ['id' => $model->id]
            );
        }

        if ($request->ajax()) {
            if ($request->hasHeader('X-Craft-Container-Id')) {
                return $this->jsonPayload([
                    'success' => false,
                    'message' => Freeform::t('Submission could not be updated.'),
                ], 422);
            }

            return $this->jsonPayload(['success' => false]);
        }

        Flash::error(Freeform::t('Submission could not be updated.'));

        return $this->edit($request, (int) $model->id, spam: true);
    }

    public function blockIpAddress(Request $request): JsonResponse
    {
        $submission = $this->spamSubmissionFromPost($request);

        $post = $this->bodyOrAll($request);
        $ip = trim((string) ($post['ip'] ?? ''));
        if (!filter_var($ip, \FILTER_VALIDATE_IP)) {
            return $this->jsonPayload([
                'success' => false,
                'message' => Freeform::t('IP Address is not valid.'),
            ]);
        }

        $integrationModel = $this->getOrCreateBlockedIpIntegration();
        if (!$integrationModel) {
            return $this->jsonPayload([
                'success' => false,
                'message' => Freeform::t('Could not create Blocked IP Addresses integration.'),
            ]);
        }

        $globalIps = $this->metadataIps($integrationModel->metadata, 'defaultIps');

        $record = $this->formIntegrationRecord($submission, $integrationModel);
        $metadata = $this->recordMetadata($record);

        $formSpecificIps = $this->metadataIps($metadata, 'ips');
        $formDefaultIps = $this->metadataIps($metadata, 'defaultIps');

        $alreadyBlocked = \in_array($ip, array_unique(array_merge($globalIps, $formSpecificIps, $formDefaultIps)), true);
        if ($alreadyBlocked) {
            return $this->jsonPayload([
                'success' => true,
                'message' => Freeform::t('IP Address is already blocked.'),
            ]);
        }

        $formSpecificIps[] = $ip;
        $metadata['ips'] = array_values($formSpecificIps);

        $record->enabled = true;
        $record->metadata = json_encode($metadata, \JSON_THROW_ON_ERROR);

        if ($record->save()) {
            return $this->jsonPayload([
                'success' => true,
                'message' => Freeform::t('IP Address blocked successfully.'),
            ]);
        }

        return $this->jsonPayload([
            'success' => false,
            'message' => Freeform::t('Could not block IP Address.'),
        ]);
    }

    private function submissionSiteCrumb(Submission $submission, bool $spam): ?array
    {
        if (!$submission::isLocalized()) {
            return null;
        }

        $sites = app(SiteSwitcher::class)->sites();
        $currentSite = $sites->firstWhere('id', $submission->siteId);
        if ($sites->count() < 2 || !$currentSite) {
            return null;
        }

        $indexPath = $spam ? self::SPAM_TEMPLATE_BASE_PATH : self::TEMPLATE_BASE_PATH;

        // Submission records belong to one site. Other sites open their own list.
        return [
            'id' => 'site-crumb',
            'icon' => Icons::earth(),
            'label' => \CraftCms\Cms\t($currentSite->name, category: 'site'),
            'items' => $sites->map(static function ($site) use ($currentSite, $indexPath, $submission): array {
                $selected = $site->id === $currentSite->id;

                return [
                    'type' => 'link',
                    'label' => \CraftCms\Cms\t($site->name, category: 'site'),
                    'href' => Url::cpUrl($selected ? $indexPath.'/'.$submission->id : $indexPath, ['site' => $site->handle]),
                    'selected' => $selected,
                ];
            })->all(),
        ];
    }

    private function renderSubmissionEditor(Submission $submission, bool $spam, bool $hasUnsavedChanges = false): CpScreenResponse|Response
    {
        $id = $submission->id;

        $layout = $submission->getForm()->getLayout();
        $statuses = [];
        foreach ($this->statuses->getAllStatuses() as $statusId => $status) {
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

        $noteRecord = SubmissionNoteRecord::softAvailable()
            ? SoftSubmissionNoteRecord::findOne(['submissionId' => $id])
            : SubmissionNoteRecord::findOne(['submissionId' => $id]);

        $variables = [
            'form' => $submission->getForm(),
            'submission' => $submission,
            'submissionUpdatedTimestamp' => $submission->dateUpdated
                ? I18N::getFormatter()->asTimestamp($submission->dateUpdated, 'short', true)
                : null,
            'submissionHasUnsavedChanges' => $hasUnsavedChanges,
            'layout' => $layout,
            'title' => $submission->title,
            'statuses' => $statuses,
            'note' => $noteRecord?->note,
            'continueEditingUrl' => $spam ? 'freeform/spam/{id}' : 'freeform/submissions/{id}',
            'submissionSiteCrumb' => $this->submissionSiteCrumb($submission, $spam),
            'tabs' => $tabs,
            'sidebarHtml' => $submission->getSidebarHtml(true),
            'submissionActivity' => $this->submissionActivity($submission),
        ];

        if ($spam) {
            $variables['isSubmissionIpAddressBlocked'] = $this->isSubmissionIpAddressBlocked($submission);
        }

        $replies = app(SubmissionReplyService::class);
        if (Schema::hasTable(SubmissionReplyRecord::TABLE) && $replies->canView($submission)) {
            $canSend = $replies->canSend();
            $recipients = $canSend ? $replies->getRecipients($submission) : [];
            $insertableValues = $recipients ? $replies->getInsertableValues($submission) : [];
            $history = $replies->getHistory($submission->id);
            $responseSummary = $replies->getResponseSummary($history);
            $replyState = $replies->getReplyState($submission, $responseSummary['sentCount'] > 0);
            $variables['submissionReplies'] = [
                'history' => $history,
                'senderProfileUrls' => $replies->getSenderProfileUrls($history),
                'responseSummary' => $responseSummary,
                'replyState' => $replyState,
                'replyDismissal' => 'dismissed' === $replyState && !$history ? $replies->getReplyDismissal($submission, currentUserElement()) : null,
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

        $response = $this->renderCpScreen(
            ($spam ? self::SPAM_TEMPLATE_BASE_PATH : self::TEMPLATE_BASE_PATH).'/edit',
            $variables,
            static function (): void {
                SoftAssetRegistrar::register(Craft6CpLegacyAsset::class, SubmissionEditLegacyAsset::class);
                app(FreeformDispatcher::class)->dispatch(new RegisterEditAssetsEvent(app(\CraftCms\Cms\View\HtmlStack::class)));
            },
        );

        if ($response instanceof CpScreenResponse && request()->wantsJson()) {
            // Craft uses the screen action to show Save and post from the slideout.
            $response
                ->action(Url::cpUrl($spam ? 'freeform/spam/allow' : 'freeform/submissions/save'))
                ->submitButtonLabel($spam ? Freeform::t('Approve') : \CraftCms\Cms\t('Save', category: 'app'))
            ;
        }

        return $response;
    }

    /** @return array{array<string, mixed>, array<string, list<string>>, list<int>} */
    private function prepareSubmissionValues(Submission $submission, array $post): array
    {
        $fields = $submission->getFieldCollection();
        $repeaters = $fields->getList(RepeaterField::class);
        $values = [];
        $errors = [];
        $uploaded = [];

        $pendingValue = static function (string $uid) use ($fields, $post): ?FieldInterface {
            $field = $fields->get($uid);

            return $field ? (clone $field)->setValue($post[$field->getHandle()] ?? null) : null;
        };

        $form = $submission->getForm();
        foreach ($repeaters as $repeater) {
            $handle = $repeater->getHandle();
            if (\array_key_exists($handle, $post)) {
                $repeater->acceptPost($post[$handle], $repeater->getValue());
                $repeater->validateForSubmissionEdit($form, $pendingValue);
                if (!$repeater->isValid()) {
                    $errors += [$handle => $repeater->getErrors()] + $repeater->getItemErrors();
                }
            }

            $values[$handle] = $repeater->getValue();
        }

        foreach ($fields->getList(AiField::class) as $field) {
            $values[$field->getHandle()] = $field->getValue();
        }

        if ($errors) {
            return [$values, $errors, $uploaded];
        }

        foreach ($repeaters as $repeater) {
            $handle = $repeater->getHandle();
            if (!\array_key_exists($handle, $post)) {
                continue;
            }

            try {
                $uploaded = [...$uploaded, ...Freeform::getInstance()->files->uploadRepeaterFiles($repeater, $form)];
            } catch (FileUploadException) {
                $errors = [$handle => $repeater->getErrors()] + $repeater->getItemErrors();

                break;
            }

            $values[$handle] = $repeater->getValue();
        }

        return [$values, $errors, $uploaded];
    }

    private function submissionValueErrors(Request $request, Submission $submission, array $post, array $errors, bool $spam = false): CpScreenResponse|JsonResponse|Response
    {
        if ($request->ajax()) {
            return $this->jsonPayload(['success' => false, 'errors' => $errors], 422);
        }

        $submission->setFormFieldValues($post, override: false);
        Flash::error(Freeform::t('Review the highlighted fields before saving the submission.'));
        $site = ($submission->siteId ? Sites::getSiteById($submission->siteId) : null) ?? Sites::getCurrentSite();
        Sites::setCurrentSite($site);

        return $this->renderSubmissionEditor($submission, $spam, hasUnsavedChanges: true);
    }

    private function finalizeSubmissionUploads(array $assetIds): void
    {
        if (!$assetIds) {
            return;
        }

        $records = UnfinalizedFileRecord::softAvailable()
            ? SoftUnfinalizedFileRecord::findAll(['assetId' => $assetIds])
            : UnfinalizedFileRecord::findAll(['assetId' => $assetIds]);
        foreach ($records as $record) {
            $record->delete();
        }
    }

    private function service(bool $spam): SubmissionsService
    {
        return $spam ? $this->spamSubmissions : $this->submissions;
    }

    private function exportQuery(Request $request): SubmissionQuery
    {
        $post = $this->bodyOrAll($request);
        $raw = $post['submissionIds'] ?? '';
        $submissionIds = explode(',', \is_string($raw) ? $raw : '');

        return Submission::find()->id($submissionIds);
    }

    private function checkExportPermissions(Form $form): void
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
            throw new AccessDeniedHttpException('User is not permitted to perform this action');
        }
    }

    private function requireSubmissionManagePermission(Submission $submission): void
    {
        if (!PermissionHelper::checkPermission(Freeform::PERMISSION_SUBMISSIONS_MANAGE)) {
            PermissionHelper::requirePermission(
                PermissionHelper::prepareNestedPermission(
                    Freeform::PERMISSION_SUBMISSIONS_MANAGE,
                    $submission->formId
                )
            );
        }
    }

    private function spamSubmissionFromPost(Request $request): SpamSubmission
    {
        $post = $this->bodyOrAll($request);
        $id = $post['id'] ?? null;

        /** @var null|SpamSubmission $submission */
        $submission = $this->spamSubmissions->getSubmissionById($id);
        if (!$submission) {
            throw new FreeformException(Freeform::t('Submission not found'));
        }

        $this->requireSubmissionManagePermission($submission);

        return $submission;
    }

    private function isSubmissionIpAddressBlocked(Submission $submission): bool
    {
        $ip = trim((string) ($submission->ip ?? ''));
        if (!$ip || !filter_var($ip, \FILTER_VALIDATE_IP)) {
            return false;
        }

        $integrationModel = $this->integrations->getByHandle('blockedIpAddresses');
        if (!$integrationModel) {
            return false;
        }

        $globalIps = $this->metadataIps($integrationModel->metadata, 'defaultIps');
        if (\in_array($ip, $globalIps, true)) {
            return true;
        }

        $record = FormIntegrationRecord::findOne([
            'formId' => $submission->formId,
            'integrationId' => $integrationModel->id,
        ]);

        if (!$record) {
            return false;
        }

        $metadata = $this->recordMetadata($record);
        $formSpecificIps = $this->metadataIps($metadata, 'ips');
        $formDefaultIps = $this->metadataIps($metadata, 'defaultIps');

        return \in_array($ip, array_unique(array_merge($formSpecificIps, $formDefaultIps)), true);
    }

    private function getOrCreateBlockedIpIntegration(): ?IntegrationModel
    {
        $integrationModel = $this->integrations->getByHandle('blockedIpAddresses');
        if ($integrationModel) {
            return $integrationModel;
        }

        $integrationModel = IntegrationModel::create(Type::TYPE_SPAM_BLOCK);
        $integrationModel->name = 'Blocked IP Addresses';
        $integrationModel->handle = 'blockedIpAddresses';
        $integrationModel->class = BlockIpAddresses::class;
        $integrationModel->enabled = true;
        $integrationModel->metadata = [
            'enabledByDefault' => false,
            'defaultIps' => [],
        ];

        $integration = $integrationModel->getIntegrationObject();

        return $this->integrations->save($integrationModel, $integration)
            ? $integrationModel
            : null;
    }

    private function formIntegrationRecord(Submission $submission, IntegrationModel $integrationModel): FormIntegrationRecord
    {
        $record = FormIntegrationRecord::findOne([
            'formId' => $submission->formId,
            'integrationId' => $integrationModel->id,
        ]);

        if ($record) {
            return $record;
        }

        $record = new FormIntegrationRecord();
        $record->formId = $submission->formId;
        $record->integrationId = $integrationModel->id;

        return $record;
    }

    /**
     * @return list<string>
     */
    private function metadataIps(array $metadata, string $key): array
    {
        $ips = $metadata[$key] ?? [];
        if (\is_string($ips)) {
            $ips = preg_split('/\r\n|\r|\n/', $ips);
        }

        if (!\is_array($ips)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map('trim', $ips))));
    }

    /**
     * @return array<string, mixed>
     */
    private function recordMetadata(?FormIntegrationRecord $record): array
    {
        return JsonHelper::decode($record?->metadata ?? '{}', true) ?: [];
    }

    /**
     * @return array<string, mixed>
     */
    private function bodyOrAll(Request $request): array
    {
        $post = $this->body($request);

        return [] !== $post ? $post : $request->all();
    }

    private function submissionActivity(Submission $submission): ?array
    {
        if (!PermissionHelper::checkPermission(Freeform::PERMISSION_ACTIVITY_ACCESS)
            && !PermissionHelper::checkPermission(Freeform::PERMISSION_SETTINGS_ACCESS)) {
            return null;
        }

        try {
            $cutoff = ActivityService::cutoff(Freeform::getInstance()->getSettings());
            $rows = ActivityQuery::submissionTimeline((int) $submission->formId, (int) $submission->id, $cutoff);
            $events = array_map(ActivityPresentation::present(...), $rows);
            $levels = array_column(array_filter($events, static fn (array $event): bool => !$event['isResolved']), 'level');
            $attention = \in_array('error', $levels, true) ? 'error' : (\in_array('warning', $levels, true) ? 'warning' : null);
            if ('error' !== $attention && ActivityQuery::SUBMISSION_TIMELINE_LIMIT === \count($rows)) {
                $attention = ActivityQuery::submissionAttention((int) $submission->formId, (int) $submission->id, $cutoff);
            }

            return ['events' => $events, 'unavailable' => false, 'attention' => $attention];
        } catch (\Throwable) {
            return ['events' => [], 'unavailable' => true];
        }
    }
}
