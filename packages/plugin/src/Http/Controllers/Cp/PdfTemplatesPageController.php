<?php

namespace Solspace\Freeform\Http\Controllers\Cp;

use CraftCms\Cms\Http\Responses\CpScreenResponse;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Support\Flash;
use CraftCms\Cms\Support\Url;
use CraftCms\Cms\View\TemplateMode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\AuthorizesFreeformRequests;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Http\Controllers\Cp\Concerns\RendersCpTemplates;
use Solspace\Freeform\Library\Cp\NotificationTemplateAssetUsage;
use Solspace\Freeform\Library\Database\SoftSchema;
use Solspace\Freeform\Library\DataObjects\NotificationTemplate;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Resources\Craft6CpLegacyAsset;
use Solspace\Freeform\Library\Resources\NotificationIndexLegacyAsset;
use Solspace\Freeform\Library\Resources\PdfTemplateEditorLegacyAsset;
use Solspace\Freeform\Library\Resources\SoftAssetRegistrar;
use Solspace\Freeform\Library\Templates\NotificationTemplateTwig;
use Solspace\Freeform\Models\Eloquent\PdfTemplateRepository;
use Solspace\Freeform\Records\NotificationTemplateRecord;
use Solspace\Freeform\Records\PdfTemplateRecord;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Twig\Error\Error as TwigError;

/**
 * Native Craft 6 CP HTML pages: PDF templates.
 *
 * Port of the Yii `pdf\PdfTemplatesController` *page* actions; renders the unchanged `freeform/pdf-templates`
 * Twig templates:
 *
 *  `GET …/notifications/pdf-templates` → {@see self::index()} (`PDF_TEMPLATES_ACCESS`)
 *  `GET …/notifications/pdf-templates/new` → {@see self::create()} (`PDF_TEMPLATES_MANAGE`)
 *  `GET …/notifications/pdf-templates/{id}` → {@see self::edit()} (`PDF_TEMPLATES_MANAGE`; 404 unknown id)
 *  `GET …/settings/pdf-templates[/new|/{id}]` → {@see self::legacy()} — redirect to the new URL, keeping `?site`
 *
 * Mutations: `save` / `delete` / `duplicate` / `preview` / `preview-submissions`.
 *
 * Craft6 layout (+ editor twin on edit) via {@see SoftAssetRegistrar}.
 * Reads/writes via Eloquent when
 * {@see PdfTemplateRepository} is available.
 */
final class PdfTemplatesPageController
{
    use AuthorizesFreeformRequests;
    use ReadsRequestBody;
    use RendersCpTemplates;
    use RespondsWithSerializedJson;

    public function index(NotificationTemplateAssetUsage $usage): CpScreenResponse|Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_PDF_TEMPLATES_ACCESS);
        SoftAssetRegistrar::register(Craft6CpLegacyAsset::class, NotificationIndexLegacyAsset::class);

        [$resolved, $rows] = PdfTemplateRepository::gate()->attempt(
            static fn (PdfTemplateRepository $repository): array => $repository->indexRows(),
            __METHOD__,
        );
        if ($resolved) {
            $templates = [];
            foreach ($rows as $row) {
                $templates[(int) $row['id']] = PdfTemplateRecord::fromRow($row);
            }
        } else {
            $templates = PdfTemplateRecord::find()
                ->select(['id', 'name', 'description', 'fileName'])
                ->orderBy(['sortOrder' => \SORT_ASC])
                ->indexBy('id')
                ->all()
            ;
        }

        return $this->renderCpScreen('freeform/pdf-templates', [
            'title' => Freeform::t('PDF Templates'),
            'templates' => $templates,
            'templateUsage' => $templates ? $usage->assignments('pdfs') : [],
            'readOnly' => false,
        ]);
    }

    public function create(): CpScreenResponse|Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_PDF_TEMPLATES_MANAGE);

        $record = new PdfTemplateRecord();
        $record->name = 'New PDF Template';

        return $this->editForm($record);
    }

    public function edit(int $id): CpScreenResponse|Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_PDF_TEMPLATES_MANAGE);

        [$resolved, $row] = PdfTemplateRepository::gate()->attempt(
            static fn (PdfTemplateRepository $repository): ?array => $repository->findRowById($id),
            __METHOD__,
        );
        if ($resolved) {
            $record = $row ? PdfTemplateRecord::fromRow($row) : null;
        } else {
            $record = PdfTemplateRecord::findOne($id);
        }

        if (!$record) {
            throw new NotFoundHttpException(Freeform::t('PDF Template not found'));
        }

        return $this->editForm($record);
    }

    public function legacy(Request $request, ?string $id = null): RedirectResponse
    {
        $this->requireFreeformPermission(
            null === $id ? Freeform::PERMISSION_PDF_TEMPLATES_ACCESS : Freeform::PERMISSION_PDF_TEMPLATES_MANAGE,
        );

        $site = $request->query('site');

        return redirect()->to(Url::cpUrl(
            'freeform/notifications/pdf-templates'.(null !== $id ? '/'.$id : ''),
            \is_string($site) && '' !== $site ? ['site' => $site] : [],
        ));
    }

    public function save(Request $request): CpScreenResponse|JsonResponse|RedirectResponse|Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_PDF_TEMPLATES_MANAGE);

        $post = $this->body($request);
        $advancedTwig = $this->requestedAdvancedTwig($post);
        $record = DB::transaction(function () use ($post, $advancedTwig): PdfTemplateRecord {
            $record = $this->newOrExisting($post['id'] ?? null);
            $this->saveTemplate($record, $post, $advancedTwig);

            return $record;
        });

        if ($record->errors()->isNotEmpty()) {
            if ($request->ajax()) {
                return $this->jsonPayload(['success' => false, 'errors' => $record->getErrors()]);
            }

            Flash::error(Freeform::t('PDF template not saved.'));

            return $this->editForm($record);
        }

        if ($request->ajax()) {
            return $this->jsonPayload(['success' => true]);
        }

        Flash::success(Freeform::t('PDF template saved.'));

        return $this->redirectAfterSave($post['redirect'] ?? null, 'freeform/notifications/pdf-templates', [
            'id' => $record->id,
        ]);
    }

    public function delete(Request $request): JsonResponse
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_PDF_TEMPLATES_MANAGE);

        $id = $this->body($request)['id'] ?? null;
        DB::transaction(static function () use ($id): void {
            $record = is_numeric($id) ? PdfTemplateRecord::query()->lockForUpdate()->find((int) $id) : null;
            if ($record?->hasAdvancedTwigApproval() && !PermissionHelper::isAdmin()) {
                throw new AccessDeniedHttpException(Freeform::t('Only administrators can delete advanced PDF templates.'));
            }

            if ($record && PdfTemplateRepository::isAvailable()) {
                (new PdfTemplateRepository())->deleteById((int) $record->id);
            } else {
                $record?->delete();
            }
        });

        return $this->jsonPayload(['success' => true]);
    }

    public function duplicate(Request $request): JsonResponse
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_PDF_TEMPLATES_MANAGE);

        $id = $this->body($request)['id'] ?? null;
        if (!filter_var($id, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
            throw new BadRequestHttpException(Freeform::t('Invalid PDF template ID.'));
        }

        $source = PdfTemplateRecord::findOne((int) $id);
        if (!$source) {
            throw new NotFoundHttpException(Freeform::t('PDF Template not found'));
        }

        $record = new PdfTemplateRecord();
        $record->setAttributes($source->getAttributes(['name', 'description', 'fileName', 'body']));
        $record->name = mb_substr(Freeform::t('Copy of {name}', ['name' => $source->name]), 0, 255);
        $record->setAdvancedTwigApproval(false);
        $record->sortOrder = PdfTemplateRepository::isAvailable()
            ? (new PdfTemplateRepository())->maxSortOrder() + 1
            : (int) DB::table(SoftSchema::softName(PdfTemplateRecord::TABLE))->max('sortOrder') + 1;
        if (!$this->persistPdfTemplate($record)) {
            return $this->jsonPayload([
                'success' => false,
                'message' => Freeform::t('Unable to duplicate this PDF template.'),
                'errors' => $record->getErrors(),
            ], 422);
        }

        return $this->jsonPayload(['success' => true, 'id' => $record->id]);
    }

    public function previewSubmissions(Request $request): JsonResponse
    {
        $post = $this->body($request);
        $formId = self::previewId($post['formId'] ?? null);
        $this->requirePreviewPermissions($formId);

        $query = Submission::find()->formId($formId)->status(null)->orderBy('elements.dateCreated', 'desc')->orderBy('elements.id', 'desc');
        $search = trim((string) ($post['search'] ?? ''));
        if ('' !== $search) {
            if (ctype_digit($search)) {
                $query->id((int) $search);
            } else {
                $query->search($search);
            }
        }

        $offset = max(0, (int) ($post['offset'] ?? 0));
        $submissions = $query->offset($offset)->limit(51)->all();

        return $this->jsonPayload([
            'submissions' => array_map(static fn (Submission $submission) => [
                'value' => $submission->id,
                'label' => '#'.$submission->id.' — '.$submission->title.' ('.$submission->dateCreated->format('Y-m-d H:i').')',
            ], \array_slice($submissions, 0, 50)),
            'hasMore' => \count($submissions) > 50,
        ]);
    }

    public function preview(Request $request): JsonResponse
    {
        $post = $this->body($request);
        $formId = self::previewId($post['formId'] ?? null);
        $this->requirePreviewPermissions($formId);
        $submissionId = self::previewId($post['submissionId'] ?? null);
        $submission = Submission::find()->id($submissionId)->formId($formId)->status(null)->one();
        if (!$submission) {
            throw new NotFoundHttpException(Freeform::t('Submission not found for this form.'));
        }

        $body = $post['body'] ?? null;
        $fileName = $post['fileName'] ?? null;
        if (!\is_string($body) || !\is_string($fileName) || '' === trim($body) || '' === trim($fileName)) {
            throw new BadRequestHttpException(Freeform::t('Enter a PDF body and file name before previewing.'));
        }

        $originalSoftMode = TemplateMode::get();
        $originalSite = Sites::getCurrentSite();
        $originalLanguage = app()->getLocale();

        try {
            $approvedTemplate = null;
            if (filter_var($post['advancedTwig'] ?? false, \FILTER_VALIDATE_BOOL)) {
                $id = filter_var($post['templateId'] ?? null, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                $approvedTemplate = $id ? PdfTemplateRecord::findOne($id) : null;
                if (!$approvedTemplate?->isAdvancedTwigApproved() || !$approvedTemplate->matchesTwigSource($fileName, $body)) {
                    return $this->jsonPayload(['message' => Freeform::t('Save this version with advanced Twig enabled before previewing it.')], 422);
                }
            }

            $site = Sites::getSiteById($submission->siteId);
            if ($site) {
                Sites::setCurrentSite($site);
                app()->setLocale($site->language);
            }
            TemplateMode::set(TemplateMode::Site);

            $form = Freeform::getInstance()->forms->getFormById($formId, $site?->handle);
            if (!$form) {
                throw new NotFoundHttpException(Freeform::t('Form not found.'));
            }
            $form->valuesFromSubmission($submission);
            $form->setSubmission($submission);

            $record = NotificationTemplateRecord::create();
            $record->id = 'pdf-preview';
            $record->uid = 'pdf-preview';
            $record->name = 'PDF preview';
            $record->handle = 'pdf-preview';
            $template = NotificationTemplate::fromRecord($record);
            $mailer = Freeform::getInstance()->mailer;
            $variables = $mailer->compileTwigVariables($form, $template, $submission);
            $pdf = $approvedTemplate
                ? $mailer->renderSavedPdf($approvedTemplate, $variables)
                : $mailer->renderPdf($body, $fileName, $variables);

            return $this->jsonPayload(['fileName' => $pdf['fileName'], 'pdf' => base64_encode($pdf['content'])]);
        } catch (\Throwable $exception) {
            $message = $exception->getMessage();
            if ($exception instanceof TwigError) {
                $message = $exception->getRawMessage();
                if ($exception->getTemplateLine() > 0) {
                    $message .= ' '.Freeform::t('Line {line}.', ['line' => $exception->getTemplateLine()]);
                }
            }

            return $this->jsonPayload(['message' => Freeform::t('Unable to preview PDF: ').$message], 422);
        } finally {
            TemplateMode::set($originalSoftMode);
            Sites::setCurrentSite($originalSite);
            app()->setLocale($originalLanguage);
        }
    }

    private function editForm(PdfTemplateRecord $record): CpScreenResponse|Response
    {
        $forms = Freeform::getInstance()->forms;
        $previewForms = [];
        if (PermissionHelper::checkPermission(Freeform::PERMISSION_SUBMISSIONS_ACCESS)) {
            $allowedIds = array_map('intval', $forms->getAllowedReadFormIds());
            foreach ($forms->getAllForms(true) as $form) {
                if (\in_array($form->getId(), $allowedIds, true)) {
                    $previewForms[] = ['value' => $form->getId(), 'label' => $form->getName(), 'color' => $form->getColor()];
                }
            }
        }

        return $this->renderCpScreen('freeform/pdf-templates/edit', [
            'template' => $record,
            'canChangeAdvancedTwig' => PermissionHelper::isAdmin(),
            'advancedTwigReadOnly' => $record->hasAdvancedTwigApproval() && !NotificationTemplateTwig::canEditAdvancedSource(),
            'continueEditingUrl' => 'freeform/notifications/pdf-templates/{id}',
            'title' => $record->name ?: 'New PDF Template',
            'readOnly' => false,
            'previewForms' => $previewForms,
        ], static fn () => SoftAssetRegistrar::register(Craft6CpLegacyAsset::class, PdfTemplateEditorLegacyAsset::class));
    }

    private function persistPdfTemplate(PdfTemplateRecord $record): bool
    {
        if (!PdfTemplateRepository::isAvailable()) {
            return (bool) $record->save();
        }

        if (!$record->validate()) {
            return false;
        }

        $repository = new PdfTemplateRepository();
        $attributes = [
            'name' => $record->name,
            'description' => $record->description,
            'fileName' => $record->fileName,
            'body' => $record->body,
            'advancedTwigFingerprint' => $record->getAttribute('advancedTwigFingerprint'),
            'sortOrder' => (int) ($record->sortOrder ?? 0),
        ];
        $row = $record->id
            ? $repository->updateRow((int) $record->id, $attributes)
            : $repository->createRow($attributes);
        if (null === $row) {
            return false;
        }
        PdfTemplateRecord::hydrateFromRow($record, $row);

        return true;
    }

    private function newOrExisting(mixed $id): PdfTemplateRecord
    {
        if (null !== $id && '' !== $id) {
            $id = filter_var($id, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$id) {
                throw new BadRequestHttpException(Freeform::t('Invalid PDF template ID.'));
            }

            return PdfTemplateRecord::query()->lockForUpdate()->find($id)
                ?? throw new NotFoundHttpException(Freeform::t('PDF Template not found'));
        }

        $record = new PdfTemplateRecord();
        $record->name = 'New PDF Template';
        $record->body = '';

        return $record;
    }

    private function requestedAdvancedTwig(array $post): ?bool
    {
        if (!\array_key_exists('advancedTwig', $post)) {
            return null;
        }
        if (!PermissionHelper::isAdmin()) {
            throw new AccessDeniedHttpException(Freeform::t('Only administrators can change advanced Twig.'));
        }

        return match ($post['advancedTwig']) {
            true, 1, '1' => true,
            false, 0, '0', '' => false,
            default => throw new BadRequestHttpException(Freeform::t('Choose whether to allow advanced Twig.')),
        };
    }

    private function saveTemplate(PdfTemplateRecord $record, array $post, ?bool $advancedTwig): void
    {
        $fileName = $post['fileName'] ?? (string) $record->fileName;
        $body = $post['body'] ?? $record->getBody();
        if (!\is_string($fileName) || !\is_string($body)) {
            throw new BadRequestHttpException(Freeform::t('Enter the PDF source as text.'));
        }

        $changed = !$record->matchesTwigSource($fileName, $body);
        if ($record->hasAdvancedTwigApproval() && $changed && !NotificationTemplateTwig::canEditAdvancedSource()) {
            throw new AccessDeniedHttpException(Freeform::t('Ask an administrator for access to edit advanced PDF template source.'));
        }

        $advancedTwig ??= $record->isAdvancedTwigApproved();
        unset($post['fileName'], $post['body']);
        $record->setAttributes($post);
        if ($changed) {
            $record->fileName = $fileName;
            $record->body = $body;
        }
        $record->setAdvancedTwigApproval($advancedTwig);

        if (!$advancedTwig && !$record->validateRestrictedTwig()) {
            return;
        }
        if (!$this->persistPdfTemplate($record) && $record->errors()->isEmpty()) {
            $record->addError('name', Freeform::t('PDF template not saved.'));
        }
    }

    private function requirePreviewPermissions(int $formId): void
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_PDF_TEMPLATES_MANAGE);
        $this->requireFreeformPermission(Freeform::PERMISSION_SUBMISSIONS_ACCESS);
        $allowedIds = array_map('intval', Freeform::getInstance()->forms->getAllowedReadFormIds());
        if (!\in_array($formId, $allowedIds, true)) {
            throw new AccessDeniedHttpException(Freeform::t('You do not have permission to read submissions for this form.'));
        }
    }

    private static function previewId(mixed $value): int
    {
        $id = filter_var($value, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (false === $id) {
            throw new BadRequestHttpException(Freeform::t('Select a form and an existing submission.'));
        }

        return $id;
    }
}
