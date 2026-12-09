<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Solspace\Freeform\Bundles\Transformers\Builder\Form\FormTransformer;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Helpers\SitesHelper;
use Solspace\Freeform\Services\FormsService;
use Symfony\Component\HttpFoundation\Response;

final class FormsIndexController
{
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly FormsService $forms,
        private readonly FormTransformer $formTransformer,
    ) {}

    public function __invoke(Request $request): Response
    {
        PermissionHelper::requirePermission(Freeform::PERMISSION_FORMS_ACCESS);

        $site = SitesHelper::getCurrentCpPageSiteHandle();
        if (Freeform::getInstance()->settings->isSitesEnabled()) {
            $site = $request->string('site')->trim()->value() ?: $site;
        }

        return $this->serializedJson($this->formTransformer->transformList($this->forms->getAllForms(sites: $site)));
    }

    public function compact(): JsonResponse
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
