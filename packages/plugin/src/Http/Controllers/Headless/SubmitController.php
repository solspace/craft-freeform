<?php

namespace Solspace\Freeform\Http\Controllers\Headless;

use Illuminate\Http\Request;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\Headless\HeadlessAccessService;
use Solspace\Freeform\Services\Headless\HeadlessResponseHelper;
use Solspace\Freeform\Services\Headless\HeadlessSubmitService;
use Symfony\Component\HttpFoundation\Response;

/**
 * `POST|OPTIONS freeform/api[/native]/forms/{handle}/submit` — headless form submit endpoint.
 */
final class SubmitController extends HeadlessController
{
    public function __construct(
        HeadlessAccessService $access,
        HeadlessResponseHelper $responses,
        FormsService $forms,
        FreeformDispatcher $dispatcher,
        private readonly HeadlessSubmitService $submissions,
    ) {
        parent::__construct($access, $responses, $forms, $dispatcher);
    }

    public function __invoke(Request $request, string $handle): Response
    {
        return $this->handle($request, $handle, null, function () use ($request, $handle) {
            $this->access->requireEnabled();

            $form = $this->requireForm($handle);
            $this->access->requireSubmitAccess($form);

            $payload = $this->submissions->submit($form, $request);

            return $this->json($payload, self::submitStatus($payload), noStore: true);
        });
    }
}
