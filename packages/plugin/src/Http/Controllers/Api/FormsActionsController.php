<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Bundles\Form\Limiting\LimitedUsers\LimitedUserChecker;
use Solspace\Freeform\Bundles\Persistence\Duplication\FormDuplicator;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\AuthorizesFreeformRequests;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\Helpers\SitesHelper;
use Solspace\Freeform\Records\FormRecord;
use Solspace\Freeform\Services\FormGroupsService;
use Solspace\Freeform\Services\FormPreviewService;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\FormStatsService;
use Solspace\Freeform\Services\FormTrashService;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Native Craft 6 CP endpoints — form actions from the forms index.
 *
 *  `POST freeform/api/native/forms/{id}/clone` → {@see self::cloneForm()} 204
 *  `POST freeform/api/native/forms/{id}/archive` → {@see self::archive()} 204 (toggles)
 *  `POST freeform/api/native/forms/sort` → {@see self::sort()} 204 body `{orderedFormIds[]}`
 *  `POST freeform/api/native/forms/delete` → {@see self::delete()} 204 body `{id}`
 *  `GET freeform/api/native/forms/{id}/preview-templates` → {@see self::previewTemplates()}
 *  `GET freeform/api/native/forms/{id}/stats` → {@see self::stats()}
 *
 * Mirror the same-named actions of Yii {@see FormsController}: per-form
 * `FORMS_MANAGE` (clone/archive/sort/preview-templates/stats), `FORMS_MANAGE` + `FORMS_DELETE` (delete,
 * both global-or-nested, then again for the posted id), Lite+ for clone/archive, and the preview tab
 * limited-user gate for `preview-templates`. Statuses and bodies are unchanged.
 *
 * Behaviour differences vs Yii:
 *  `sort` ignores entries of `orderedFormIds` that are not positive integers (Yii passed them to the
 *    `UPDATE` as-is); `order` still counts only the accepted ids, in the posted order.
 *  A failed clone is a 500 `HttpException` (Yii: `FreeformException`, also a 500).
 *  The routes are method-restricted (`POST`/`GET`); Yii answered any verb.
 *
 * **Not ported:** `POST …/preview` (renders the form through the Yii view with isolated asset bundles —
 * needs the view stack), `GET …/builder`, and the AI generation endpoints.
 *
 * Dependencies: form ActiveRecord + the duplicator / deletion
 * pipeline (ActiveRecord), `SitesHelper`.
 */
final class FormsActionsController
{
    use AuthorizesFreeformRequests;
    use ReadsRequestBody;
    use RespondsWithSerializedJson;

    public const DEFAULT_STATS_DAYS = 90;

    public function __construct(
        private readonly FormsService $forms,
        private readonly FormDuplicator $formDuplicator,
        private readonly FormGroupsService $formGroups,
        private readonly FormPreviewService $previewService,
        private readonly FormStatsService $statsService,
        private readonly LimitedUserChecker $limitedUserChecker,
    ) {}

    public function cloneForm(int $id): Response
    {
        $this->requireFormPermission($id);
        $this->requireLiteOrAbove();

        if (!$this->formDuplicator->clone($id)) {
            throw new HttpException(500, 'Could not duplicate form');
        }

        return $this->emptyJson(204);
    }

    public function archive(int $id): Response
    {
        $this->requireFormPermission($id);
        $this->requireLiteOrAbove();

        $form = $this->forms->getFormById($id);
        if (!$form) {
            throw new NotFoundHttpException("Form with ID {$id} not found");
        }

        DB::table(FormRecord::TABLE_STD)
            ->where('id', $id)
            ->update(['dateArchived' => self::toggledArchiveDate($form->getDateArchived())])
        ;

        if (Freeform::getInstance()->isPro()) {
            $this->formGroups->deleteById($id);
        }

        return $this->emptyJson(204);
    }

    public function sort(Request $request): Response
    {
        $this->requireFormPermission();

        $orderedFormIds = self::parseOrderedFormIds($this->body($request)['orderedFormIds'] ?? []);

        foreach ($orderedFormIds as $order => $id) {
            DB::table(FormRecord::TABLE_STD)
                ->where('id', $id)
                ->update(['order' => $order])
            ;
        }

        return $this->emptyJson(204);
    }

    public function delete(Request $request): Response
    {
        $this->requireFormPermission(null, Freeform::PERMISSION_FORMS_DELETE);

        $id = self::parseFormId($this->body($request)['id'] ?? null);
        if (!$id) {
            throw new NotFoundHttpException('No form ID provided');
        }

        $this->requireFormPermission($id);
        $this->requireFormPermission($id, Freeform::PERMISSION_FORMS_DELETE);

        try {
            app(FormTrashService::class)->moveToTrash($id);
        } catch (\DomainException $exception) {
            throw new ConflictHttpException($exception->getMessage(), $exception);
        }

        return $this->emptyJson(204);
    }

    public function trash(Request $request, FormTrashService $trash): Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_FORMS_ACCESS);
        $this->requireFreeformPermission(Freeform::PERMISSION_FORMS_DELETE);

        if ($request->isMethod('GET')) {
            $formatter = new \IntlDateFormatter(app()->getLocale(), \IntlDateFormatter::MEDIUM, \IntlDateFormatter::NONE);
            $rows = $trash->listForms();
            foreach ($rows as &$row) {
                $date = new \DateTimeImmutable($row['dateTrashed'], new \DateTimeZone('UTC'));
                $date = $date->setTimezone(new \DateTimeZone(date_default_timezone_get()));
                $row['id'] = (int) $row['id'];
                $row['trashedDate'] = $date->format('Y-m-d');
                $row['dateTrashed'] = $formatter->format($date) ?: $row['trashedDate'];
                $row['trashedFromMerge'] = (bool) $row['trashedFromMerge'];
            }

            $response = $this->jsonPayload($rows);
        } else {
            $body = $this->body($request);
            $action = $body['trashAction'] ?? null;
            $id = $body['trashedForm'] ?? null;
            if (!\in_array($action, ['restore', 'purge'], true) || !\is_scalar($id) || !ctype_digit((string) $id)) {
                throw new BadRequestHttpException();
            }

            try {
                $trash->change((int) $id, 'purge' === $action);
            } catch (\DomainException $exception) {
                throw new ConflictHttpException($exception->getMessage(), $exception);
            }

            $response = $this->emptyJson(204);
        }

        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    public function previewTemplates(int $id): JsonResponse
    {
        $this->requirePreviewPermission($id);

        $form = $this->forms->getFormById($id, SitesHelper::getCurrentCpPageSiteHandle());
        if (!$form || $form->getDateArchived()) {
            throw new NotFoundHttpException('Form not found');
        }

        return $this->jsonPayload($this->previewService->getSampleTemplateOptions());
    }

    public function stats(Request $request, int $id): JsonResponse
    {
        $this->requireFormPermission($id);

        if (!$this->forms->getFormById($id)) {
            throw new NotFoundHttpException("Form with ID {$id} not found");
        }

        return $this->jsonPayload($this->statsService->getStats($id, self::parseDays($request->query('days'))));
    }

    /**
     * Archiving toggles: an archived form is restored, an active one is archived today (`Y-m-d`).
     */
    public static function toggledArchiveDate(mixed $currentDateArchived, ?\DateTimeInterface $now = null): ?string
    {
        if ($currentDateArchived) {
            return null;
        }

        return ($now ?? new \DateTime())->format('Y-m-d');
    }

    /**
     * Keeps positive-integer ids in the posted order; anything else is dropped.
     *
     * @return list<int>
     */
    public static function parseOrderedFormIds(mixed $value): array
    {
        if (!\is_array($value)) {
            return [];
        }

        $ids = [];
        foreach ($value as $id) {
            $int = filter_var($id, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($int) {
                $ids[] = $int;
            }
        }

        return $ids;
    }

    /**
     * Yii `(int) post('id')`: anything that is not an integer-like value is 0 (→ 404).
     */
    public static function parseFormId(mixed $value): int
    {
        return \is_scalar($value) ? (int) $value : 0;
    }

    /**
     * Yii `(int) getQueryParam('days', 90)`.
     */
    public static function parseDays(mixed $value): int
    {
        return \is_scalar($value) ? (int) $value : self::DEFAULT_STATS_DAYS;
    }

    private function requirePreviewPermission(int $id): void
    {
        if (!$this->limitedUserChecker->can('preview.tab')) {
            throw new AccessDeniedHttpException('User is not permitted to preview forms');
        }

        $this->requireFormPermission($id);
    }
}
