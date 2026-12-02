<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Helpers\SitesHelper;
use Solspace\Freeform\Services\FormsService;

/**
 * Native Craft 6 / Laravel CP endpoint.
 *
 * Read-only forms index using container-bound {@see FormsService}.
 * Legacy Yii route `freeform/api/forms` remains for the builder; this path proves
 * HasRoutes + DI without the Yii module controller stack.
 */
final class FormsIndexController
{
    public function __construct(
        private readonly FormsService $forms,
    ) {}

    public function __invoke(): JsonResponse
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_FORMS_ACCESS);

        $site = SitesHelper::getCurrentCpPageSiteHandle();
        $forms = $this->forms->getAllNonArchivedForms(orderByName: true, sites: $site);

        return response()
            ->json(self::toPayload($forms))
            ->header('Cache-Control', 'no-store, private')
        ;
    }

    /**
     * @param Form[] $forms
     *
     * @return list<array{id: ?int, uid: string, name: string, handle: string}>
     */
    public static function toPayload(array $forms): array
    {
        return array_values(array_map(
            static fn (Form $form) => [
                'id' => $form->getId(),
                'uid' => $form->getUid(),
                'name' => $form->getName(),
                'handle' => $form->getHandle(),
            ],
            $forms,
        ));
    }
}
