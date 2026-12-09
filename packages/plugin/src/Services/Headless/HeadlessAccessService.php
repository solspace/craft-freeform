<?php

namespace Solspace\Freeform\Services\Headless;

use CraftCms\Cms\Cms;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Helpers\ComparisonHelper;
use Solspace\Freeform\Services\Headless\Profile\HeadlessProfileRegistry;
use Solspace\Freeform\Services\SettingsService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Global and per-form headless access checks.
 */
class HeadlessAccessService
{
    public function __construct(private SettingsService $settings) {}

    public function isEnabled(): bool
    {
        return $this->getConfiguredEnabled() ?? $this->settings->getSettingsModel()->headlessEnabled;
    }

    public function getConfiguredEnabled(): ?bool
    {
        $config = $this->getHeadlessConfig();

        return \array_key_exists('enabled', $config) ? (bool) $config['enabled'] : null;
    }

    /**
     * @return string[]
     */
    public function getGlobalAllowedOrigins(): array
    {
        $origins = $this->getHeadlessConfig()['allowedOrigins'] ?? [];

        return \is_array($origins) ? $origins : [];
    }

    public function requireEnabled(): void
    {
        if (!$this->isEnabled()) {
            throw new NotFoundHttpException('Headless API is not enabled.');
        }
    }

    public function canExposeManifest(Form $form): bool
    {
        if (!$this->isEnabled()) {
            return false;
        }

        return $this->getFormAccess($form->getHandle(), $form->getSettings()->getGeneral()->allowHeadlessAccess)['exposeManifest'];
    }

    public function canSubmit(Form $form): bool
    {
        if (!$this->isEnabled()) {
            return false;
        }

        return $this->getFormAccess($form->getHandle(), $form->getSettings()->getGeneral()->allowHeadlessAccess)['allowSubmit'];
    }

    public function isFormConfigured(string $handle): bool
    {
        return \array_key_exists($handle, $this->getConfiguredForms());
    }

    /** @return array<string, array{exposeManifest: bool, allowSubmit: bool}> */
    public function getConfiguredFormAccess(): array
    {
        $forms = $this->getConfiguredForms();
        $access = [];
        foreach (array_keys($forms) as $handle) {
            $access[$handle] = $this->resolveFormAccess($forms, (string) $handle, false);
        }

        return $access;
    }

    /** @return array{exposeManifest: bool, allowSubmit: bool} */
    public function getFormAccess(string $handle, bool $allowHeadlessAccess): array
    {
        return $this->resolveFormAccess($this->getConfiguredForms(), $handle, $allowHeadlessAccess);
    }

    /** @param iterable<Form> $forms */
    public function hasFormsWithPublicAccess(iterable $forms): bool
    {
        $configuredForms = $this->getConfiguredForms();
        foreach ($forms as $form) {
            $access = $this->resolveFormAccess(
                $configuredForms,
                $form->getHandle(),
                $form->getSettings()->getGeneral()->allowHeadlessAccess,
            );
            if ($access['exposeManifest'] || $access['allowSubmit']) {
                return true;
            }
        }

        return false;
    }

    public function handleChangeGrantsAccess(?string $currentHandle, string $newHandle, bool $allowHeadlessAccess): bool
    {
        if ($newHandle === $currentHandle) {
            return false;
        }

        $current = null === $currentHandle ? [] : $this->getFormAccess($currentHandle, $allowHeadlessAccess);
        $next = $this->getFormAccess($newHandle, $allowHeadlessAccess);

        return [] !== array_diff_key(array_filter($next), array_filter($current));
    }

    public function requireManifestAccess(Form $form): void
    {
        $this->requireEnabled();

        if (!$this->canExposeManifest($form)) {
            throw new AccessDeniedHttpException('Manifest access is not enabled for this form.');
        }
    }

    public function requireSubmitAccess(Form $form): void
    {
        $this->requireEnabled();

        if (!$this->canSubmit($form)) {
            throw new AccessDeniedHttpException('Submit access is not enabled for this form.');
        }
    }

    /**
     * @return string[]
     */
    public function getEffectiveOrigins(Form $form): array
    {
        $formConfig = $this->getFormHeadlessConfig($form);
        $formOrigins = $formConfig['allowedOrigins'] ?? [];

        if (!\is_array($formOrigins)) {
            $formOrigins = [];
        }

        return array_values(array_unique(array_merge($this->getGlobalAllowedOrigins(), $formOrigins)));
    }

    /**
     * Merges global, per-form, and per-profile origins for CORS.
     *
     * @return string[]
     */
    public function resolveCorsOrigins(?string $formHandle = null, ?string $profileName = null): array
    {
        $origins = [];

        if ($formHandle) {
            $form = Freeform::getInstance()->forms->getFormByHandle($formHandle);
            if ($form) {
                $origins = $this->getEffectiveOrigins($form);
            }
        }

        if ($profileName) {
            $profile = app(HeadlessProfileRegistry::class)->get($profileName);
            if ($profile) {
                if ([] === $origins && '' !== $profile->formHandle) {
                    $form = Freeform::getInstance()->forms->getFormByHandle($profile->formHandle);
                    if ($form) {
                        $origins = $this->getEffectiveOrigins($form);
                    }
                }

                $origins = array_merge($origins, $profile->allowedOrigins);
            }
        }

        if ([] === $origins) {
            $origins = $this->getGlobalAllowedOrigins();
        }

        if ([] === $origins) {
            $general = Cms::config()->allowedGraphqlOrigins ?? null;
            $origins = '*' === $general ? ['*'] : (\is_array($general) ? $general : [$general]);
        }

        return $this->normalizeOriginsForRequest(array_values(array_unique($origins)));
    }

    /**
     * Origins for shared headless endpoints (e.g. CSRF tokens) that are not form-scoped.
     * Unions global, per-form, and per-profile allowedOrigins.
     *
     * @return string[]
     */
    public function resolveSharedCorsOrigins(): array
    {
        $origins = $this->getGlobalAllowedOrigins();
        foreach ($this->getConfiguredForms() as $formConfig) {
            if (!\is_array($formConfig)) {
                continue;
            }

            $formOrigins = $formConfig['allowedOrigins'] ?? [];
            if (\is_array($formOrigins) && [] !== $formOrigins) {
                $origins = array_merge($origins, $formOrigins);
            }
        }

        foreach (app(HeadlessProfileRegistry::class)->all() as $profile) {
            if ([] !== $profile->allowedOrigins) {
                $origins = array_merge($origins, $profile->allowedOrigins);
            }
        }

        if ([] === $origins) {
            $general = Cms::config()->allowedGraphqlOrigins ?? null;
            $origins = '*' === $general ? ['*'] : (\is_array($general) ? $general : [$general]);
        }

        return $this->normalizeOriginsForRequest(array_values(array_unique($origins)));
    }

    /**
     * Expands wildcard origin patterns to include the current request Origin when it matches.
     *
     * @param string[] $origins
     *
     * @return string[]
     */
    private function normalizeOriginsForRequest(array $origins): array
    {
        $requestOrigin = request()->header('Origin');
        if (!$requestOrigin) {
            return $origins;
        }

        $normalized = [];
        foreach ($origins as $origin) {
            $normalized[] = $origin;

            if (str_contains($origin, '*') && ComparisonHelper::stringMatchesWildcard($origin, $requestOrigin)) {
                $normalized[] = $requestOrigin;
            }
        }

        return array_values(array_unique($normalized));
    }

    /**
     * @return array<string, mixed>
     */
    private function getFormHeadlessConfig(Form $form): array
    {
        $settings = $this->getConfiguredForms()[$form->getHandle()] ?? null;

        return \is_array($settings) ? $settings : [];
    }

    private function getConfiguredForms(): array
    {
        $forms = $this->getHeadlessConfig()['forms'] ?? [];

        return \is_array($forms) ? $forms : [];
    }

    /** @return array{exposeManifest: bool, allowSubmit: bool} */
    private function resolveFormAccess(array $forms, string $handle, bool $allowHeadlessAccess): array
    {
        if (!\array_key_exists($handle, $forms)) {
            return ['exposeManifest' => $allowHeadlessAccess, 'allowSubmit' => $allowHeadlessAccess];
        }

        $config = \is_array($forms[$handle]) ? $forms[$handle] : [];
        if (\array_key_exists('publicAccess', $config)) {
            $publicAccess = true === $config['publicAccess'];

            return ['exposeManifest' => $publicAccess, 'allowSubmit' => $publicAccess];
        }

        return [
            'exposeManifest' => (bool) ($config['exposeManifest'] ?? false),
            'allowSubmit' => (bool) ($config['allowSubmit'] ?? false),
        ];
    }

    private function getHeadlessConfig(): array
    {
        $config = config('craft.freeform', []);
        $headless = \is_array($config) ? ($config['headless'] ?? null) : null;

        return \is_array($headless) ? $headless : [];
    }
}
