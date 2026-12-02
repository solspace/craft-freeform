<?php

namespace Solspace\Freeform\Http\Controllers\Headless;

use CraftCms\Cms\User\Elements\User;
use Illuminate\Http\Request;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\ElementHelper;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\Headless\HeadlessAccessService;
use Solspace\Freeform\Services\Headless\HeadlessResponseHelper;
use Solspace\Freeform\Services\Headless\HeadlessSubmitService;
use Solspace\Freeform\Services\Headless\Profile\ContextProviderInterface;
use Solspace\Freeform\Services\Headless\Profile\ProfileAccessService;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * `POST|OPTIONS freeform/api/native/manifests/{profile}/submit` — port of Yii
 * `api\headless\ProfileSubmitController::actionPost()`.
 */
final class ProfileSubmitController extends HeadlessController
{
    public function __construct(
        HeadlessAccessService $access,
        HeadlessResponseHelper $responses,
        FormsService $forms,
        FreeformDispatcher $dispatcher,
        private readonly HeadlessSubmitService $submissions,
        private readonly ProfileAccessService $profiles,
    ) {
        parent::__construct($access, $responses, $forms, $dispatcher);
    }

    public function __invoke(Request $request, string $profile): Response
    {
        return $this->handle($request, null, $profile, function () use ($profile) {
            $this->access->requireEnabled();

            $authorized = $this->profiles->authorizeSubmit($profile);
            $headlessProfile = $authorized['profile'];

            $form = $this->forms->getFormByHandle($headlessProfile->formHandle);
            if (!$form) {
                throw new NotFoundHttpException(\sprintf('Form "%s" not found.', $headlessProfile->formHandle));
            }

            $overrides = $this->resolveOverrides($form, $authorized['provider'], $authorized['properties']);

            $payload = $this->submissions->submit($form, request(), $overrides);

            return $this->json($payload, self::submitStatus($payload), noStore: true);
        });
    }

    /**
     * Hidden / locked profile fields must use provider defaults — clients cannot invent those values on submit.
     *
     * @param array<string, mixed> $defaults provider default values by field handle
     * @param string[]             $hidden
     * @param string[]             $locked
     *
     * @return array<string, mixed>
     */
    public static function protectedOverrides(array $defaults, array $hidden, array $locked): array
    {
        $overrides = [];
        foreach (array_unique(array_merge($hidden, $locked)) as $handle) {
            if (\array_key_exists($handle, $defaults)) {
                $overrides[$handle] = $defaults[$handle];
            }
        }

        return $overrides;
    }

    /**
     * @param array<string, mixed> $properties
     *
     * @return array<string, mixed>
     */
    private function resolveOverrides(Form $form, ?ContextProviderInterface $provider, array $properties): array
    {
        if (!$provider) {
            return [];
        }

        $user = $this->currentUser();

        return self::protectedOverrides(
            $provider->getDefaultValues($form, $properties, $user),
            $provider->getHiddenFieldHandles($form, $properties, $user),
            $provider->getLockedFieldHandles($form, $properties, $user),
        );
    }

    private function currentUser(): ?User
    {
        return ElementHelper::currentUserElement();
    }
}
