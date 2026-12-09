<?php

namespace Solspace\Freeform\Http\Controllers\Headless;

use Illuminate\Http\Request;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\Headless\HeadlessAccessService;
use Solspace\Freeform\Services\Headless\HeadlessResponseHelper;
use Solspace\Freeform\Services\Headless\ManifestService;
use Solspace\Freeform\Services\Headless\Profile\ProfileAccessService;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * `GET|OPTIONS freeform/api/native/manifests/{profile}/manifest` — port of Yii
 * `api\headless\ProfileManifestController::actionGet()`.
 */
final class ProfileManifestController extends HeadlessController
{
    public function __construct(
        HeadlessAccessService $access,
        HeadlessResponseHelper $responses,
        FormsService $forms,
        FreeformDispatcher $dispatcher,
        private readonly ManifestService $manifests,
        private readonly ProfileAccessService $profiles,
    ) {
        parent::__construct($access, $responses, $forms, $dispatcher);
    }

    public function __invoke(Request $request, string $profile): Response
    {
        return $this->handle($request, null, $profile, function () use ($profile) {
            $this->access->requireEnabled();

            $authorized = $this->profiles->authorizeManifest($profile);
            $headlessProfile = $authorized['profile'];

            $form = $this->forms->getFormByHandle($headlessProfile->formHandle);
            if (!$form) {
                throw new NotFoundHttpException(\sprintf('Form "%s" not found.', $headlessProfile->formHandle));
            }

            $manifest = $this->manifests->buildProfileManifest(
                $form,
                $headlessProfile,
                $authorized['properties'],
                $authorized['provider'],
            );

            $response = $this->json($this->responses->success($manifest));
            $response->headers->add($this->responses->profileManifestCacheHeaders($headlessProfile));

            return $response;
        });
    }
}
