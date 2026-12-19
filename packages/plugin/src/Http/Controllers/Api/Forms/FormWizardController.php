<?php

namespace Solspace\Freeform\Http\Controllers\Api\Forms;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\AuthorizesFreeformRequests;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Http\Controllers\Concerns\TranslatesYiiExceptions;
use Solspace\Freeform\Services\FormPreviewService;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\FormWizardService;
use Symfony\Component\HttpFoundation\Response;

use function CraftCms\Cms\craftAuth;

/**
 * Native Craft 6 CP endpoints — guided form setup wizard.
 *
 *  `GET freeform/api/native/forms/wizard` → {@see self::options()} wizard options
 *  `POST freeform/api/native/forms/wizard/preview` → {@see self::preview()} rendered preview of the draft form
 *  `POST freeform/api/native/forms/wizard/create` → {@see self::create()} 200 `{id, handle}`
 *  `POST freeform/api/native/forms/wizard/create-starting-point` → {@see self::createStartingPoint()}
 *
 * All endpoints require `PERMISSION_FORMS_CREATE`; `InvalidArgumentException`
 * from the wizard service is a 400 `{message}`; `create` requires a UUID-shaped `requestToken` (400 otherwise),
 * serialises retries through a per-user/token mutex (409 while another request holds it) and caches the created
 * form id for an hour so a retry after a lost response returns the same form instead of creating a second one.
 * Responses are `no-store`.
 *
 * Dependencies: `Craft app->mutex` / `cache` / `user` for the idempotency lock, wizard form creation
 * (ActiveRecord), `FormPreviewService` isolated asset rendering (Craft view) →.
 */
final class FormWizardController
{
    use AuthorizesFreeformRequests;
    use ReadsRequestBody;
    use RespondsWithSerializedJson;
    use TranslatesYiiExceptions;

    public const TOKEN_PATTERN = '/^[a-f0-9-]{36}$/';
    public const CACHE_TTL = 3600;

    public function __construct(
        private readonly FormWizardService $wizard,
        private readonly FormPreviewService $previewService,
        private readonly FormsService $forms,
    ) {}

    public function options(): Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_FORMS_CREATE);

        return $this->jsonPayload($this->wizard->options());
    }

    public function preview(Request $request): Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_FORMS_CREATE);

        try {
            $form = $this->translatingYiiExceptions(fn () => $this->wizard->preview($this->body($request)));

            return $this->jsonPayload($this->translatingYiiExceptions(fn () => $this->previewService->render($form)));
        } catch (\InvalidArgumentException $exception) {
            return $this->jsonPayload(['message' => $exception->getMessage()], 400);
        }
    }

    public function create(Request $request): Response
    {
        return $this->persistDraft($request);
    }

    public function createStartingPoint(Request $request): Response
    {
        return $this->persistDraft($request, quickSetup: true);
    }

    public static function isValidRequestToken(mixed $token): bool
    {
        return \is_string($token) && 1 === preg_match(self::TOKEN_PATTERN, $token);
    }

    /**
     * Same cache/mutex key as the Yii controller, so a Yii and a native request for one token share the lock.
     */
    public static function idempotencyKey(int $userId, string $token): string
    {
        return 'freeform-wizard:'.$userId.':'.$token;
    }

    private function persistDraft(Request $request, bool $quickSetup = false): Response
    {
        $this->requireFreeformPermission(Freeform::PERMISSION_FORMS_CREATE);

        $body = $this->body($request);

        $token = $body['requestToken'] ?? null;
        if (!self::isValidRequestToken($token)) {
            return $this->jsonPayload(['message' => Freeform::t('Reopen guided setup and try again.')], 400);
        }

        $key = self::idempotencyKey((int) (craftAuth()->id() ?? 0), $token);
        $lock = Cache::lock($key, 10);
        if (!$lock->get()) {
            return $this->jsonPayload(['message' => Freeform::t('Your form is still being created. Please wait before trying again.')], 409);
        }

        try {
            $id = Cache::get($key);
            if (!$id) {
                if ($quickSetup && !$this->wizard->canUseQuickSetupStartingPoints()) {
                    throw new \InvalidArgumentException(Freeform::t('Starting points are disabled in Quick Setup. Create a blank form.'));
                }

                $id = $this->translatingYiiExceptions(fn () => $this->wizard->create($body))->getId();
                Cache::put($key, $id, self::CACHE_TTL);
            }

            return $this->jsonPayload(['id' => $id, 'handle' => $this->forms->getFormById($id)?->getHandle()]);
        } catch (\InvalidArgumentException $exception) {
            return $this->jsonPayload(['message' => $exception->getMessage()], 400);
        } finally {
            $lock->release();
        }
    }
}
