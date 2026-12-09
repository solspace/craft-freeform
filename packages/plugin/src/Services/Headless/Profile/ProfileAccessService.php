<?php

namespace Solspace\Freeform\Services\Headless\Profile;

use CraftCms\Cms\User\Elements\User;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\ElementHelper;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

/**
 * Access checks for named headless manifest profiles.
 */
class ProfileAccessService
{
    /** @var string[] */
    private const UNSAFE_TOP_LEVEL_KEYS = [
        'elementId',
        'submissionId',
        'userId',
        'id',
        'uid',
    ];

    public function __construct(
        private HeadlessProfileRegistry $registry,
        private ProfilePropertyExtractor $propertyExtractor,
    ) {}

    public function getProfile(string $profileName): HeadlessProfile
    {
        $profile = $this->registry->get($profileName);
        if (!$profile) {
            throw new BadRequestHttpException(\sprintf('Unknown manifest profile "%s".', $profileName));
        }

        return $profile;
    }

    /**
     * @return array{profile: HeadlessProfile, properties: array<string, mixed>, provider: ?ContextProviderInterface}
     */
    public function authorizeManifest(string $profileName): array
    {
        $profile = $this->getProfile($profileName);
        $this->rejectUnsafeRequestParameters();
        $this->requireSignedTokenWhenConfigured($profile);
        $properties = $this->propertyExtractor->extract($profile->properties);
        $user = $this->resolveUser($profile);
        $provider = $this->resolveProvider($profile);

        if ($profile->requiresAuth && !$user) {
            throw new UnauthorizedHttpException('Authentication is required for this profile.');
        }

        if ($provider && !$provider->canAccessManifest($this->resolveForm($profile), $properties, $user)) {
            throw new AccessDeniedHttpException('You are not permitted to access this manifest.');
        }

        return [
            'profile' => $profile,
            'properties' => $properties,
            'provider' => $provider,
        ];
    }

    /**
     * @return array{profile: HeadlessProfile, properties: array<string, mixed>, provider: ?ContextProviderInterface}
     */
    public function authorizeSubmit(string $profileName): array
    {
        $context = $this->authorizeManifest($profileName);
        $profile = $context['profile'];

        if (!$profile->allowSubmit) {
            throw new AccessDeniedHttpException('Submit is not allowed for this profile.');
        }

        $provider = $context['provider'];
        $user = $this->resolveUser($profile);

        if ($provider && !$provider->canSubmit($this->resolveForm($profile), $context['properties'], $user)) {
            throw new AccessDeniedHttpException('You are not permitted to submit through this profile.');
        }

        return $context;
    }

    public function rejectUnsafeRequestParameters(): void
    {
        foreach (self::UNSAFE_TOP_LEVEL_KEYS as $key) {
            if (null !== request()->query($key) || null !== request()->post($key)) {
                throw new BadRequestHttpException(\sprintf(
                    'Raw identifier "%s" is not accepted. Use an explicit profile with allow-listed properties.',
                    $key
                ));
            }
        }
    }

    /**
     * When a profile opts into signed context, require a token via
     * X-Freeform-Context or context.token. Cryptographic verification of the
     * token payload is; until then this fails closed on absence so the
     * flag is not a silent no-op.
     */
    private function requireSignedTokenWhenConfigured(HeadlessProfile $profile): void
    {
        if (!$profile->requiresSignedToken) {
            return;
        }

        $token = $this->resolveSignedContextToken();
        if (null === $token || '' === $token) {
            throw new AccessDeniedHttpException(
                'A signed context token is required for this profile (X-Freeform-Context or context.token).'
            );
        }
    }

    private function resolveSignedContextToken(): ?string
    {
        $header = request()->header('X-Freeform-Context');
        if (\is_string($header) && '' !== trim($header)) {
            return trim($header);
        }

        $fromContext = $this->tokenFromContextValue(request()->post('context'));
        if (null !== $fromContext) {
            return $fromContext;
        }

        // Multipart submits nest JSON under `_freeform`.
        $meta = request()->post('_freeform');
        if (\is_string($meta) && '' !== $meta) {
            $decoded = json_decode($meta, true);
            if (\is_array($decoded)) {
                $fromMeta = $this->tokenFromContextValue($decoded['context'] ?? null);
                if (null !== $fromMeta) {
                    return $fromMeta;
                }
            }
        }

        $queryToken = request()->query('contextToken');
        if (\is_string($queryToken) && '' !== trim($queryToken)) {
            return trim($queryToken);
        }

        return null;
    }

    private function tokenFromContextValue(mixed $context): ?string
    {
        if (!\is_array($context) || !isset($context['token']) || !\is_string($context['token'])) {
            return null;
        }

        $token = trim($context['token']);

        return '' !== $token ? $token : null;
    }

    private function resolveUser(HeadlessProfile $profile): ?User
    {
        return ElementHelper::currentUserElement();
    }

    private function resolveProvider(HeadlessProfile $profile): ?ContextProviderInterface
    {
        $class = $profile->contextProviderClass;
        if (!$class) {
            return null;
        }

        if (!class_exists($class)) {
            throw new BadRequestHttpException(\sprintf('Context provider "%s" is not available.', $class));
        }

        $instance = app($class);
        if (!$instance instanceof ContextProviderInterface) {
            throw new BadRequestHttpException(\sprintf('Context provider "%s" must implement ContextProviderInterface.', $class));
        }

        return $instance;
    }

    private function resolveForm(HeadlessProfile $profile): Form
    {
        $form = Freeform::getInstance()->forms->getFormByHandle($profile->formHandle);
        if (!$form) {
            throw new BadRequestHttpException(\sprintf('Form "%s" is not available for profile "%s".', $profile->formHandle, $profile->name));
        }

        return $form;
    }
}
