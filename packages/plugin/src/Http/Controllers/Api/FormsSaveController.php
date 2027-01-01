<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Bundles\Persistence\ContentTables\FormContentTable;
use Solspace\Freeform\controllers\api\FormsController;
use Solspace\Freeform\Events\Forms\AfterSavePersistFormEvent;
use Solspace\Freeform\Events\Forms\CreatePersistFormEvent;
use Solspace\Freeform\Events\Forms\PersistFormEvent;
use Solspace\Freeform\Events\Forms\UpdatePersistFormEvent;
use Solspace\Freeform\Events\Forms\UpsertPersistFormEvent;
use Solspace\Freeform\Form\Managers\ContentManager;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Exceptions\Api\ApiException;
use Solspace\Freeform\Library\Exceptions\FormSaveRejectedException;
use Solspace\Freeform\Library\Helpers\FormSavePayloadGuard;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Services\FormMergeService;
use Solspace\Freeform\Services\FormsService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Native Craft 6 CP endpoint — persist a form from the builder.
 *
 * `POST freeform/api/native/forms` (create) and `POST freeform/api/native/forms/{id}` (update)
 * mirror Yii {@see FormsController::post()}
 * (`POST freeform/api/forms[/{id}]`):
 *
 *  per-form `PERMISSION_FORMS_MANAGE` (global or nested `manage:{id}`; `manage:0` for a new form)
 *  preview CSS/JS URL and `allowHtmlEmbeds` admin gates via {@see FormSavePayloadGuard}
 *  the unchanged persist pipeline: Update → Upsert → AfterSave phases (stopping at the first
 *    phase that reports errors) dispatched through {@see FreeformDispatcher} and carried over with
 *    {@see PersistFormEvent::toPhase()}; the Persistence bundles are not touched
 *  status `$event->getStatus() ?? 204`, body `$event->getResponseData()` (empty for 204)
 *
 * Dependencies: permission checks read `Craft app->getUser()` via {@see PermissionHelper},
 * and the Persistence/Permissions listeners use ActiveRecord and `Craft app` (Phases 4 / 6).
 */
final class FormsSaveController
{
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly FormsService $forms,
        private readonly FreeformDispatcher $dispatcher,
    ) {}

    public function __invoke(Request $request, ?int $id = null): JsonResponse|Response
    {
        self::requireManagePermission($id);

        $data = json_decode($request->getContent(), false);
        if (!$data instanceof \stdClass) {
            throw new BadRequestHttpException('Invalid form payload');
        }

        try {
            $errors = FormSavePayloadGuard::guard(
                $data,
                PermissionHelper::isAdmin(),
                fn (): ?object => $id ? $this->forms->getFormById($id)?->getSettings()->getGeneral() : null,
            );
        } catch (FormSaveRejectedException $exception) {
            throw 403 === $exception->getCode()
                ? new AccessDeniedHttpException($exception->getMessage())
                : new BadRequestHttpException($exception->getMessage());
        }

        if (null !== $errors) {
            return $this->serializedJson($errors, 400, ['preserve_empty_objects' => true]);
        }

        $lock = null === $id ? null : Cache::lock(FormMergeService::layoutLock($id), 300);
        if ($lock && !$lock->get()) {
            throw new ConflictHttpException(Freeform::t('This form is being updated. Try saving again.'));
        }

        try {
            $event = $this->persist($data, $id);
        } catch (ApiException $exception) {
            return $this->jsonPayload(['errors' => $exception->getErrors()->asArray()], $exception->getCode());
        } finally {
            $lock?->release();
        }

        $status = self::resolveStatus($event->getStatus());
        if (204 === $status) {
            return $this->emptyJson(204);
        }

        return $this->serializedJson($event->getResponseData(), $status);
    }

    /**
     * Same permission semantics as Yii `requireFormPermission($id)` (default `PERMISSION_FORMS_MANAGE`).
     */
    public static function isAccessGranted(bool $hasGlobalPermission, bool $hasFormPermission): bool
    {
        return $hasGlobalPermission || $hasFormPermission;
    }

    /**
     * The persist events report no status when everything saved: that is a 204.
     */
    public static function resolveStatus(?int $eventStatus): int
    {
        return $eventStatus ?? 204;
    }

    /**
     * Runs Update → Upsert → AfterSave, stopping at the first phase that carries errors.
     */
    private function persist(\stdClass $data, ?int $id): PersistFormEvent
    {
        $connection = DB::connection();
        $deferContentTable = ContentManager::hasImplicitSchemaCommits($connection);
        $event = null === $id
            ? new CreatePersistFormEvent($data)
            : new UpdatePersistFormEvent($data, $id);

        $level = $connection->transactionLevel();
        $connection->beginTransaction();

        try {
            $this->dispatcher->dispatch($event);
            if (!$event->hasErrors()) {
                $event = $event->toPhase(UpsertPersistFormEvent::class);
                $event->deferContentTable = $deferContentTable;
                $this->dispatcher->dispatch($event);
            }
            if ($event->hasErrors()) {
                $connection->rollBack($level);
                $this->forms->clearFormCache();

                return $event;
            }

            $connection->commit();
        } catch (\Throwable $exception) {
            $connection->rollBack($level);
            $this->forms->clearFormCache();

            throw $exception;
        }

        // MySQL and MariaDB commit on DDL. Apply schema changes only after validation passes.
        if ($deferContentTable) {
            app(FormContentTable::class)->createContentTable($event);
        }
        $event = $event->toPhase(AfterSavePersistFormEvent::class);
        $this->dispatcher->dispatch($event);

        return $event;
    }

    private static function requireManagePermission(?int $id): void
    {
        $permission = Freeform::PERMISSION_FORMS_MANAGE;

        $granted = self::isAccessGranted(
            PermissionHelper::checkPermission($permission),
            PermissionHelper::checkPermission(PermissionHelper::prepareNestedPermission($permission, $id ?? 0)),
        );

        if (!$granted) {
            throw new AccessDeniedHttpException('User is not permitted to perform this action');
        }
    }
}
