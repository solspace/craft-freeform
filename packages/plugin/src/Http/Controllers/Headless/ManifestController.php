<?php

namespace Solspace\Freeform\Http\Controllers\Headless;

use Illuminate\Http\Request;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\Headless\HeadlessAccessService;
use Solspace\Freeform\Services\Headless\HeadlessResponseHelper;
use Solspace\Freeform\Services\Headless\ManifestService;
use Symfony\Component\HttpFoundation\Response;

/**
 * `GET|OPTIONS freeform/api[/native]/forms/{handle}/manifest` — port of Yii `api\headless\ManifestController::actionGet()`.
 */
final class ManifestController extends HeadlessController
{
    public function __construct(
        HeadlessAccessService $access,
        HeadlessResponseHelper $responses,
        FormsService $forms,
        FreeformDispatcher $dispatcher,
        private readonly ManifestService $manifests,
    ) {
        parent::__construct($access, $responses, $forms, $dispatcher);
    }

    public function __invoke(Request $request, string $handle): Response
    {
        return $this->handle($request, $handle, null, function () use ($handle) {
            $this->access->requireEnabled();

            $form = $this->requireForm($handle);
            $this->access->requireManifestAccess($form);

            $manifest = $this->manifests->buildPublicManifest($form);

            $response = $this->json($this->responses->success($manifest));
            $response->headers->add($this->responses->publicManifestCacheHeaders($form));

            return $response;
        });
    }
}
