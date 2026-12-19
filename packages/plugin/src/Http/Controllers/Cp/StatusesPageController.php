<?php

namespace Solspace\Freeform\Http\Controllers\Cp;

use CraftCms\Cms\Http\Responses\CpScreenResponse;
use CraftCms\Cms\Support\Flash;
use CraftCms\Cms\Support\Url;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\AuthorizesFreeformRequests;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Http\Controllers\Cp\Concerns\RendersCpTemplates;
use Solspace\Freeform\Library\Helpers\SecurityHelper;
use Solspace\Freeform\Library\Resources\ColorPickerLegacyAsset;
use Solspace\Freeform\Library\Resources\Craft6CpLegacyAsset;
use Solspace\Freeform\Library\Resources\SoftAssetRegistrar;
use Solspace\Freeform\Library\Resources\StatisticsLegacyAsset;
use Solspace\Freeform\Models\StatusModel;
use Solspace\Freeform\Services\StatusesService;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Native Craft 6 CP HTML pages: submission statuses.
 *
 * Port of Yii `StatusesController`. Renders the unchanged `freeform/statuses` + `freeform/statuses/edit` CP
 * templates; every action needs `SETTINGS_ACCESS`.
 *
 *  `GET …/settings/statuses` → {@see self::index()}
 *  `GET …/settings/statuses/new` → {@see self::create()}
 *  `GET …/settings/statuses/{id}` → {@see self::edit()} (404 for an unknown id)
 *  `POST …/settings/statuses/save` → {@see self::save()} — AJAX → `{success}`; otherwise flash + redirect
 *    to the posted (signed) `redirect`, or re-render the edit page with the validation errors
 *  `POST …/settings/statuses/reorder` → {@see self::reorder()} — `{ids: "[…]"}` (AJAX) → `{success: true}`
 *  `POST …/settings/statuses/delete` → {@see self::delete()} — `{id}` (AJAX) → `{success}`; the last status is
 *    protected (400)
 *
 * Differences from Yii: an unknown status id is a plain Symfony 404 (Yii threw a global `\HttpException`, a
 * fatal); reorder/delete write through the Laravel query builder instead of `Craft app->db`; non-AJAX
 * save failures re-render the edit page directly (Yii re-ran the route through `urlManager->setRouteParams`).
 *
 * statistics / color-picker / Craft6 layout assets via {@see SoftAssetRegistrar}. Templates post to the
 * native CP URLs (`settings/statuses/save|reorder|delete`). Dependencies: `StatusModel`
 * (`craft\base\Model`), signed redirect validation.
 */
final class StatusesPageController
{
    use AuthorizesFreeformRequests;
    use ReadsRequestBody;
    use RendersCpTemplates;
    use RespondsWithSerializedJson;

    public const TABLE = 'freeform_statuses';
    public const DEFAULT_REDIRECT = 'freeform/settings/statuses';

    public function __construct(
        private readonly StatusesService $statuses,
    ) {}

    public function index(): CpScreenResponse|Response
    {
        $this->requireSettingsAccess();

        $statuses = $this->statuses->getAllStatuses();
        SoftAssetRegistrar::register(Craft6CpLegacyAsset::class, StatisticsLegacyAsset::class);

        return $this->renderCpScreen('freeform/statuses', [
            'statuses' => $statuses,
            'defaultStatusId' => $this->statuses->getDefaultStatusId(),
            'readOnly' => false,
        ]);
    }

    public function create(Request $request): CpScreenResponse|Response
    {
        $this->requireSettingsAccess();

        $query = $request->query();
        if (!\array_key_exists('duplicate', $query)) {
            return $this->editForm(StatusModel::create(), Freeform::t('Create new status'));
        }

        $id = self::statusId($query['duplicate']);
        $source = $id ? $this->statuses->getStatusById($id) : null;
        if (!$source) {
            throw new NotFoundHttpException(Freeform::t('Status with ID {id} not found', ['id' => $id]));
        }

        $suffix = 'Copy';
        $copyNumber = 2;
        do {
            $handle = mb_substr($source->handle, 0, 255 - \strlen($suffix)).$suffix;
            $suffix = 'Copy'.$copyNumber++;
        } while ($this->statuses->getStatusByHandle($handle));

        $copy = new StatusModel([
            'name' => mb_substr(Freeform::t('Copy of {name}', ['name' => $source->name]), 0, 255),
            'handle' => $handle,
            'color' => $source->color,
        ]);

        return $this->editForm($copy, Freeform::t('Create new status'));
    }

    public function edit(int $id): CpScreenResponse|Response
    {
        $this->requireSettingsAccess();

        $model = $this->statuses->getStatusById($id);
        if (!$model) {
            throw new NotFoundHttpException(Freeform::t('Status with ID {id} not found', ['id' => $id]));
        }

        return $this->editForm($model, $model->name);
    }

    public function save(Request $request): CpScreenResponse|JsonResponse|RedirectResponse|Response
    {
        $this->requireSettingsAccess();

        $post = $this->body($request);
        $statusId = self::statusId($post['statusId'] ?? null);

        $status = $this->newOrExisting($statusId);
        $status->setAttributes($post);

        if ($this->statuses->save($status)) {
            if ($request->ajax()) {
                return $this->jsonPayload(['success' => true]);
            }

            Flash::success(Freeform::t('Status saved.'));
            session()->flash(Freeform::t('Status saved.'));

            return redirect()->to(Url::cpUrl(self::redirectPath($post['redirect'] ?? null, $status->id)));
        }

        if ($request->ajax()) {
            return $this->jsonPayload(['success' => false]);
        }

        Flash::error(Freeform::t('Status not saved.'));

        return $this->editForm($status, $status->name ?: Freeform::t('Create new status'), $status->getErrors());
    }

    public function reorder(Request $request): JsonResponse
    {
        $this->requireAjax($request);
        $this->requireSettingsAccess();

        try {
            $order = 1;
            foreach (self::idList($this->body($request)['ids'] ?? '[]') as $id) {
                DB::table(self::TABLE)->where('id', $id)->update(['sortOrder' => $order++]);
            }

            return $this->jsonPayload(['success' => true]);
        } catch (\Throwable $exception) {
            return $this->jsonPayload(['error' => $exception->getMessage()], 400);
        }
    }

    public function delete(Request $request): JsonResponse
    {
        $this->requireAjax($request);
        $this->requireSettingsAccess();

        $post = $this->body($request);
        $statusId = self::statusId($post['id'] ?? null);
        $replacementStatusId = self::statusId($post['replacementStatusId'] ?? null);
        if (null === $statusId || (\array_key_exists('replacementStatusId', $post) && null === $replacementStatusId)) {
            return $this->jsonPayload(['success' => false], 400);
        }

        $statusIds = array_map('intval', $this->statuses->getAllStatusIds());
        if (!\in_array($statusId, $statusIds, true)) {
            return $this->jsonPayload(['success' => true]);
        }

        if (!self::canDelete(\count($statusIds))) {
            return $this->jsonPayload([
                'success' => false,
                'message' => Freeform::t('You cannot delete the last status.'),
            ], 400);
        }

        $deleted = $this->statuses->deleteById($statusId, $replacementStatusId);

        return $this->jsonPayload(['success' => $deleted], $deleted ? 200 : 409);
    }

    /**
     * Statuses may only be deleted while more than one exists.
     */
    public static function canDelete(int $statusCount): bool
    {
        return $statusCount > 1;
    }

    /**
     * @return int[] positive ids from a JSON-encoded list (anything else → `[]`)
     */
    public static function idList(mixed $raw): array
    {
        $decoded = \is_string($raw) ? json_decode($raw, true) : $raw;
        if (!\is_array($decoded) || (\is_string($raw) && !array_is_list($decoded))) {
            return [];
        }

        return array_values(array_filter(
            array_map(static fn ($id): int => \is_scalar($id) ? (int) $id : 0, $decoded),
            static fn (int $id): bool => $id > 0,
        ));
    }

    public static function statusId(mixed $value): ?int
    {
        $id = \is_scalar($value) ? (int) $value : 0;

        return $id > 0 ? $id : null;
    }

    /**
     * CP path to redirect to after a successful save: the signed `redirect` input (Craft's `redirectInput()`),
     * falling back to the statuses index when it is missing, unsigned or tampered with.
     */
    public static function redirectPath(mixed $signed, ?int $id = null): string
    {
        if (!\is_string($signed) || '' === $signed) {
            return self::DEFAULT_REDIRECT;
        }

        $validated = SecurityHelper::validateData($signed);

        if (!\is_string($validated) || '' === $validated) {
            return self::DEFAULT_REDIRECT;
        }

        return null === $id ? $validated : str_replace('{id}', (string) $id, $validated);
    }

    /**
     * @param array<string, mixed> $errors
     */
    private function editForm(StatusModel $model, string $title, array $errors = []): CpScreenResponse|Response
    {
        SoftAssetRegistrar::register(
            Craft6CpLegacyAsset::class,
            StatisticsLegacyAsset::class,
            ColorPickerLegacyAsset::class,
        );

        return $this->renderCpScreen('freeform/statuses/edit', [
            'status' => $model,
            'title' => $title,
            'continueEditingUrl' => 'freeform/settings/statuses/{id}',
            'readOnly' => false,
            'errors' => $errors,
        ]);
    }

    private function newOrExisting(?int $statusId): StatusModel
    {
        if ($statusId) {
            $status = $this->statuses->getStatusById($statusId);
            if (!$status) {
                throw new NotFoundHttpException(Freeform::t('Status with ID {id} not found', ['id' => $statusId]));
            }

            return $status;
        }

        $status = StatusModel::create();
        $status->sortOrder = $this->statuses->getNextSortOrder();

        return $status;
    }

    private function requireAjax(Request $request): void
    {
        if (!$request->ajax()) {
            throw new NotFoundHttpException('Page does not exist');
        }
    }
}
