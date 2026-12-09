<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Models\StatusModel;
use Solspace\Freeform\Services\StatusesService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Native Craft 6 CP endpoint — submission statuses list.
 *
 * `GET freeform/api/native/statuses`. There is **no** legacy Yii JSON endpoint for statuses
 * (Yii `StatusesController` only renders the settings template), so this is a new read-only API
 * backed by {@see StatusesService::getAllStatuses()}. Status create/edit/save/delete stay Yii.
 *
 * Access: settings access (status management) or submissions access (status filters).
 */
final class StatusesController
{
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly StatusesService $statuses,
    ) {}

    public function __invoke(): JsonResponse
    {
        $allowed = PermissionHelper::checkPermission(Freeform::PERMISSION_SETTINGS_ACCESS)
            || PermissionHelper::checkPermission(Freeform::PERMISSION_SUBMISSIONS_ACCESS);

        if (!$allowed) {
            throw new AccessDeniedHttpException('User is not permitted to perform this action');
        }

        return $this->jsonPayload(self::toPayload(
            $this->statuses->getAllStatuses(false),
            $this->statuses->getDefaultStatusId(),
        ));
    }

    /**
     * @param StatusModel[] $statuses
     *
     * @return list<array{id: ?int, name: string, handle: string, color: string, colorHex: string, sortOrder: int, isDefault: bool}>
     */
    public static function toPayload(array $statuses, int $defaultStatusId): array
    {
        return array_values(array_map(
            static fn (StatusModel $status): array => [
                'id' => $status->id,
                'name' => $status->name,
                'handle' => $status->handle,
                'color' => $status->color,
                'colorHex' => $status->getColorHex(),
                'sortOrder' => $status->sortOrder,
                'isDefault' => null !== $status->id && $status->id === $defaultStatusId,
            ],
            $statuses,
        ));
    }
}
