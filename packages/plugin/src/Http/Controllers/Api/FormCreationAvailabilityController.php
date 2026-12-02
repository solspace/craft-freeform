<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Records\FormRecord;

/**
 * Native Craft 6 CP endpoint — form creation availability.
 *
 * `GET freeform/api/native/forms/creation-availability` mirrors Yii
 * {@see FormsController::actionCreationAvailability()}:
 * requires `PERMISSION_FORMS_CREATE`; Express edition is limited to one form (any site, archived included).
 *
 * Dependencies: `FormRecord` (ActiveRecord) existence check, `Freeform::getInstance()->edition()`.
 */
final class FormCreationAvailabilityController
{
    public function __invoke(): JsonResponse
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_FORMS_CREATE);

        $isExpress = Freeform::getInstance()->edition()->is(Freeform::EDITION_EXPRESS);

        // Match the persistence limit, including forms on other sites or hidden by permissions.
        $limitReached = $isExpress && FormRecord::find()->exists();

        return response()
            ->json(self::toPayload($limitReached))
            ->header('Cache-Control', 'no-store, private')
        ;
    }

    /**
     * @return array{canCreate: bool}
     */
    public static function toPayload(bool $limitReached): array
    {
        return ['canCreate' => !$limitReached];
    }
}
