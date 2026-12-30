<?php

namespace Solspace\Freeform\Bundles\Persistence;

use craft\web\Request;
use Solspace\Freeform\Bundles\Attributes\Form\SettingsProvider;
use Solspace\Freeform\Bundles\Form\Limiting\FormSchedule;
use Solspace\Freeform\Bundles\Form\Limiting\SubmissionLimit;
use Solspace\Freeform\Bundles\Form\SaveForm\SaveRedirectTwig;
use Solspace\Freeform\controllers\api\FormsController;
use Solspace\Freeform\Events\Forms\PersistFormEvent;
use Solspace\Freeform\Form\Settings\Implementations\BehaviorSettings;
use Solspace\Freeform\Form\Types\Regular;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Integrations\PaymentGateways\Common\PaymentFieldTwig;
use Solspace\Freeform\Integrations\Single\PostForwarding\PostForwarding;
use Solspace\Freeform\Integrations\Single\PostForwarding\PostForwardingDestination;
use Solspace\Freeform\Integrations\Single\PostForwarding\PostForwardingUrlPolicy;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Exceptions\Api\ApiException;
use Solspace\Freeform\Library\Exceptions\Api\ErrorCollection;
use Solspace\Freeform\Library\FileUploads\UploadLocationTwig;
use Solspace\Freeform\Library\FileUploads\UploadVolumePolicy;
use Solspace\Freeform\Library\Helpers\JsonHelper;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Security\ReturnUrlPolicy;
use Solspace\Freeform\Library\Templates\AdvancedTwig;
use Solspace\Freeform\Library\Templates\BasicTwig;
use Solspace\Freeform\Library\Templates\FormTemplateTwig;
use Solspace\Freeform\Library\Templates\FormTwigScope;
use Solspace\Freeform\Records\Form\FormIntegrationRecord;
use Solspace\Freeform\Records\FormRecord;
use Solspace\Freeform\Records\IntegrationRecord;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\Headless\HeadlessAccessService;
use Twig\Error\Error as TwigError;
use yii\base\Event;

class FormPersistence extends FeatureBundle
{
    public function __construct(
        private FormsService $formsService,
        private SettingsProvider $settingsProvider,
        private UploadVolumePolicy $uploadVolumePolicy,
    ) {
        Event::on(
            FormsController::class,
            FormsController::EVENT_CREATE_FORM,
            [$this, 'handleFormCreate']
        );

        Event::on(
            FormsController::class,
            FormsController::EVENT_UPDATE_FORM,
            [$this, 'handleFormUpdate']
        );
    }

    public static function getPriority(): int
    {
        return 200;
    }

    public function handleFormCreate(PersistFormEvent $event): void
    {
        $payload = $event->getPayload()->form;

        if ($this->plugin()->edition()->is(Freeform::EDITION_EXPRESS)) {
            $totalForms = FormRecord::find()->count();
            if ($totalForms >= 1) {
                $event->addErrorsToResponse(
                    'form',
                    ['name' => [Freeform::t('The Express edition only allows for one form. Please consider upgrading to the Lite or Pro edition for unlimited forms if you need more.')]]
                );

                return;
            }
        }

        $this->setUniqueHandle($payload);

        $record = FormRecord::create();
        $record->uid = $payload->uid;
        $record->type = $payload->type;

        $user = \Craft::$app->getUser()->getIdentity();
        $record->createdByUserId = $user->id;

        $this->update($event, $record);
    }

    public function handleFormUpdate(PersistFormEvent $event): void
    {
        $record = FormRecord::findOne(['id' => $event->getFormId()]);

        $this->update($event, $record);
    }

    private function update(PersistFormEvent $event, FormRecord $record): void
    {
        $payload = $event->getPayload()->form;
        $behavior = $payload->settings?->behavior ?? null;
        $isReturnUrlInactive = !$record->getIsNewRecord() && \in_array($behavior->successBehavior ?? null, [
            BehaviorSettings::SUCCESS_BEHAVIOR_RELOAD,
            BehaviorSettings::SUCCESS_BEHAVIOR_LOAD_SUCCESS_TEMPLATE,
            BehaviorSettings::SUCCESS_BEHAVIOR_REDIRECT_ENTRY,
        ], true);
        $preserveReturnUrl = false;
        if ($isReturnUrlInactive) {
            $savedBehavior = JsonHelper::decode($record->getAttribute('metadata'))->behavior ?? null;
            // The builder also shows the Return URL on forms already using this mode with advanced Twig.
            $preserveReturnUrl = $behavior->successBehavior !== ($savedBehavior->successBehavior ?? null)
                || !$record->allowAdvancedReturnUrlTwig;

            if ($preserveReturnUrl) {
                // Switching away should save the selected behavior without applying the redirect draft.
                $behavior->returnUrl = $record->getStoredReturnUrl();
            } else {
                // Allowed origins are hidden here even when the advanced Twig toggle is visible.
                $behavior->{ReturnUrlPolicy::ALLOWED_ORIGINS} = (string) $record->getAttribute(ReturnUrlPolicy::ALLOWED_ORIGINS);
            }
        }

        FormTwigEditing::validate($record, $event, prepareBasic: true);
        if ($event->hasErrors()) {
            return;
        }

        $uploadErrors = array_merge_recursive(
            $this->uploadVolumePolicy->validatePayload($event->getPayload()),
            UploadLocationTwig::validateBuilder($event),
            PaymentFieldTwig::validateBuilder($event),
        );
        if ($uploadErrors) {
            $event->addErrorsToResponse('fields', $uploadErrors);

            return;
        }
        $record->name = $payload->settings?->general?->name ?? null;
        $record->handle = $payload?->settings?->general?->handle ?? null;

        $metadata = $this->getValidatedMetadata($payload, $event);
        $this->updateLegacyTwigScopes($record, $event);
        $this->protectHeadlessAccess($record, $metadata['general'] ??= new \stdClass(), $event);
        $previousForwardingScope = (int) $record->getAttribute(FormRecord::ADVANCED_POST_FORWARDING);
        $this->updatePostForwardingDestinations($record, $event);
        if (!$event->hasErrors()) {
            $this->validatePostForwardingUrls($record, $event, $previousForwardingScope);
        }
        $this->updateAdvancedSaveRedirectTwig($record, $event);
        $advancedReturnUrl = null;
        if (!$preserveReturnUrl && isset($metadata['behavior'])) {
            $advancedReturnUrl = $this->validateReturnUrlTwig($record, $metadata['behavior'], $event);
            $this->validateReturnUrlDestinations($record, $metadata['behavior'], $event, !$isReturnUrlInactive);
        }
        $limitErrors = array_merge(
            FormSchedule::validateSettings($metadata['behavior'] ?? new \stdClass()),
            SubmissionLimit::validateSettings($metadata['behavior'] ?? new \stdClass(), $metadata['general']->storeData ?? true),
        );
        if ($limitErrors) {
            $event->addErrorsToResponse('form', ['behavior' => $limitErrors]);
        }
        $record->replaceSettingsMetadata($metadata);
        if (null !== $advancedReturnUrl) {
            $record->allowAdvancedReturnUrlTwig = $advancedReturnUrl;
        }
        $record->type = $metadata['general']->type ?? Regular::class;

        $user = \Craft::$app->getUser()->getIdentity();
        $record->updatedByUserId = $user->id;

        if ($event->hasErrors()) {
            return;
        }

        $record->dateUpdated = new \DateTime();
        if (!$record->save()) {
            $errors = $record->getErrors();
            if (!$errors) {
                throw new \RuntimeException('Could not save form.');
            }

            if ($record->getIsNewRecord()) {
                // The create-form modal uses flat errors and exposes only the name.
                if (isset($errors['handle'])) {
                    $errors['name'] = $errors['handle'];
                    unset($errors['handle']);
                }
            } else {
                // Builder controls read errors from their settings namespace.
                $errors = ['general' => $errors];
            }
            $event->addErrorsToResponse('form', $errors);

            return;
        }

        $form = $this->formsService->getFormById($record->id);
        $event->setForm($form);
        if ($isReturnUrlInactive) {
            $event->addToResponse('returnUrlSettings', [
                'returnUrl' => BasicTwig::editorSource($record->getStoredReturnUrl()),
                ReturnUrlPolicy::ALLOWED_ORIGINS => (string) $record->getAttribute(ReturnUrlPolicy::ALLOWED_ORIGINS),
                'allowAdvancedReturnUrlTwig' => (bool) $record->allowAdvancedReturnUrlTwig,
            ])->setStatus(200);
        }
    }

    private function getValidatedMetadata(\stdClass $payload, PersistFormEvent $event): array
    {
        $postedSettings = $payload->settings;
        $namespaces = $this->settingsProvider->getSettingNamespaces();

        $metadata = [];
        foreach ($namespaces as $namespace) {
            $posted = $postedSettings->{$namespace->handle} ?? new \stdClass();

            $properties = [];
            foreach ($namespace->properties as $property) {
                $handle = $property->handle;
                $value = $posted->{$handle} ?? $property->value;

                $errors = [];

                foreach ($property->validators as $validator) {
                    $errors = array_merge($errors, $validator->validate($value));
                }

                if ($errors) {
                    $event->addErrorsToResponse(
                        'form',
                        [$namespace->handle => [$handle => $errors]]
                    );
                }

                $properties[$handle] = $value;
            }

            $metadata[$namespace->handle] = (object) $properties;
        }

        return $metadata;
    }

    private function protectHeadlessAccess(FormRecord $record, \stdClass $general, PersistFormEvent $event): void
    {
        $isNew = $record->getIsNewRecord();
        $current = !$isNew && true === (JsonHelper::decode($record->metadata)->general->allowHeadlessAccess ?? false);
        $posted = $event->getPayload()->form->settings?->general;
        $requested = $isNew || !\is_object($posted) || !property_exists($posted, 'allowHeadlessAccess')
            ? $current
            : $posted->allowHeadlessAccess;
        if (!\is_bool($requested)) {
            $event->addErrorsToResponse('form', ['general' => ['allowHeadlessAccess' => [Freeform::t('Choose whether to allow headless access.')]]]);

            return;
        }

        $handle = (string) $record->handle;
        $currentHandle = $record->getOldAttribute('handle');
        $general->allowHeadlessAccess = $current;
        if ($requested === $current && $handle === $currentHandle) {
            return;
        }

        $headless = \Craft::$container->get(HeadlessAccessService::class);
        $renameGrantsAccess = $headless->handleChangeGrantsAccess($currentHandle, $handle, $current);
        if (($requested !== $current || $renameGrantsAccess)
            && !PermissionHelper::checkPermission(Freeform::PERMISSION_FORMS_MANAGE_HEADLESS_ACCESS)) {
            $errors = new ErrorCollection();
            if ($renameGrantsAccess) {
                $errors->add('form', 'general', ['handle' => [
                    Freeform::t('Changing this handle would grant public headless access. You need the Manage Headless Access permission to make this change.'),
                ]]);
            } else {
                $errors->add('permissions', 'allowHeadlessAccess', [
                    Freeform::t('You do not have permission to change headless access.'),
                ]);
            }

            throw new ApiException(403, $errors);
        }

        // Keep the saved preference when site configuration controls access.
        if ($headless->isEnabled() && !$headless->isFormConfigured($handle)) {
            $general->allowHeadlessAccess = $requested;
        }
    }

    private function updatePostForwardingDestinations(FormRecord $record, PersistFormEvent $event): void
    {
        $setting = PostForwarding::ADVANCED_DESTINATIONS;
        $current = (int) $record->getAttribute(FormRecord::ADVANCED_POST_FORWARDING);
        foreach ($event->getPayload()->integrations ?? [] as $integration) {
            $id = (int) ($integration->id ?? 0);
            $values = (array) ($integration->values ?? []);
            if ($id && $id === $current && \array_key_exists('url', $values) && !PermissionHelper::isAdmin()) {
                $override = FormIntegrationRecord::findOne(['formId' => $record->id, 'integrationId' => $id]) ?? new FormIntegrationRecord();
                $override->formId = $record->id;
                $override->integrationId = $id;
                $metadata = (array) JsonHelper::decode($override->metadata, true);
                $metadata['url'] = $values['url'];
                $override->metadata = $metadata;
                if (!PostForwardingUrlPolicy::allowsFormSave($override)) {
                    $event->addErrorsToResponse('integrations', [$id => ['url' => [Freeform::t(PostForwardingUrlPolicy::EDIT_DENIED)]]]);

                    return;
                }
            }
            if (!$id || !\array_key_exists($setting, $values)) {
                continue;
            }

            $requested = $values[$setting];
            if ($requested === ($id === $current)) {
                continue;
            }

            $request = \Craft::$app->request;
            $isAdmin = $request instanceof Request && $request->getIsCpRequest() && \Craft::$app->getUser()->getIsAdmin();
            if (!$isAdmin || !\is_bool($requested)) {
                $message = $isAdmin ? 'Choose whether to allow advanced forwarding destinations.' : 'Only admins can change advanced forwarding destinations.';
                $event->addErrorsToResponse('integrations', [$id => [$setting => [Freeform::t($message)]]]);

                return;
            }

            if ($requested && !IntegrationRecord::find()->where(['id' => $id, 'class' => PostForwarding::class])->exists()) {
                $event->addErrorsToResponse('integrations', [$id => [$setting => [Freeform::t('This integration does not support advanced forwarding destinations.')]]]);

                return;
            }

            $record->advancedPostForwardingIntegrationId = $requested ? $id : null;
        }
    }

    private function validatePostForwardingUrls(FormRecord $record, PersistFormEvent $event, int $previousScope): void
    {
        $advancedScope = (int) $record->getAttribute(FormRecord::ADVANCED_POST_FORWARDING);
        $urls = [];
        foreach ($event->getPayload()->integrations ?? [] as $integration) {
            $id = (int) ($integration->id ?? 0);
            $values = (array) ($integration->values ?? []);
            if ($id && $id !== $advancedScope && ($integration->enabled ?? true) && \array_key_exists('url', $values)) {
                $urls[$id] = $values['url'];
            }
        }

        $ids = array_keys($urls);
        if ($previousScope && $previousScope !== $advancedScope) {
            $ids[] = $previousScope;
        }
        if (!$ids) {
            return;
        }

        $integrations = IntegrationRecord::find()->where(['id' => $ids, 'class' => PostForwarding::class])->indexBy('id')->all();
        if (!$integrations) {
            return;
        }
        $savedOverrides = FormIntegrationRecord::find()
            ->where(['formId' => $record->id, 'integrationId' => array_keys($integrations)])
            ->indexBy('integrationId')
            ->all()
        ;
        $destination = new PostForwardingDestination();
        foreach ($integrations as $id => $integration) {
            $defaults = (array) JsonHelper::decode($integration->metadata, true);
            $overrides = (array) JsonHelper::decode($savedOverrides[$id]->metadata ?? null, true);
            $savedUrl = array_replace($defaults, $overrides)['url'] ?? '';
            $url = \array_key_exists($id, $urls) ? $urls[$id] : $savedUrl;
            $error = $destination->getConfigurationError($url);
            if ($error) {
                $event->addErrorsToResponse('integrations', [$id => ['url' => [Freeform::t($error)]]]);
            }
        }
    }

    private function updateAdvancedSaveRedirectTwig(FormRecord $record, PersistFormEvent $event): void
    {
        $setting = SaveRedirectTwig::SETTING;
        $requested = $event->getPayload()->form->settings?->behavior?->{$setting} ?? null;
        if (null === $requested || $requested === (bool) $record->getAttribute($setting)) {
            return;
        }

        $request = \Craft::$app->request;
        if (!\is_bool($requested) || !$request instanceof Request || !AdvancedTwig::canChange($request)) {
            $event->addErrorsToResponse('form', ['behavior' => [$setting => [Freeform::t('Only admins can change advanced Twig for Save & Continue redirects.')]]]);

            return;
        }

        $plugin = Freeform::getInstance();
        if ($requested && (!$plugin->isPro() || !$plugin->settings->getSettingsModel()->getAdvancedSaveRedirectTwigEnabled())) {
            $event->addErrorsToResponse('form', ['behavior' => [$setting => [Freeform::t('Enable advanced Twig for Save & Continue redirects in Freeform’s Form Behavior settings first.')]]]);

            return;
        }

        $record->setAttribute($setting, $requested);
    }

    private function updateLegacyTwigScopes(FormRecord $record, PersistFormEvent $event): void
    {
        $posted = $event->getPayload()->form->settings?->general ?? null;
        if (!\is_object($posted)) {
            return;
        }

        $current = (int) $record->getAttribute(FormTwigScope::COLUMN);
        $scopes = $current;
        $request = \Craft::$app->request;
        foreach (FormTwigScope::cases() as $scope) {
            $setting = $scope->setting();
            if (!property_exists($posted, $setting) || $scope->isEnabled($current) === $posted->{$setting}) {
                continue;
            }

            if (!\is_bool($posted->{$setting}) || !$request instanceof Request || !AdvancedTwig::canChange($request)) {
                $event->addErrorsToResponse('form', ['general' => [$setting => [Freeform::t('Only admins can change advanced Twig for this form.')]]]);

                continue;
            }

            $scopes = $scope->withPreference($scopes, $posted->{$setting});
        }

        if ($scopes !== $current) {
            $record->setAttribute(FormTwigScope::COLUMN, $scopes);
        }
    }

    private function validateReturnUrlTwig(FormRecord $record, \stdClass $behavior, PersistFormEvent $event): ?bool
    {
        $requested = $event->getPayload()->form->settings?->behavior?->allowAdvancedReturnUrlTwig ?? null;
        unset($behavior->allowAdvancedReturnUrlTwig);

        $url = $behavior->returnUrl ?? '';
        if (!\is_string($url) || (null !== $requested && !\is_bool($requested))) {
            $event->addErrorsToResponse('form', ['behavior' => ['returnUrl' => [Freeform::t('Enter a URL and choose whether to allow advanced Twig.')]]]);

            return null;
        }

        $currentlyAdvanced = (bool) $record->getAttribute('allowAdvancedReturnUrlTwig');
        $request = \Craft::$app->request;
        $isAdmin = $request instanceof Request && $request->getIsCpRequest() && \Craft::$app->getUser()->getIsAdmin();
        if (!$isAdmin && true === $requested && !$currentlyAdvanced) {
            $event->addErrorsToResponse('form', ['behavior' => ['returnUrl' => [Freeform::t('Only admins can enable advanced Twig for a Return URL.')]]]);

            return null;
        }

        $updatedPreference = $isAdmin ? $requested : null;
        if (!($updatedPreference ?? $currentlyAdvanced) && ($url !== $record->getStoredReturnUrl() || $currentlyAdvanced)) {
            try {
                FormTemplateTwig::validate($url);
            } catch (TwigError) {
                $event->addErrorsToResponse('form', ['behavior' => ['returnUrl' => [Freeform::t('Use standard Freeform variables in the Return URL, or have an admin enable advanced Twig.')]]]);
            }
        }

        return $updatedPreference;
    }

    private function validateReturnUrlDestinations(FormRecord $record, \stdClass $behavior, PersistFormEvent $event, bool $originsVisible): void
    {
        $existing = (string) $record->getAttribute(ReturnUrlPolicy::ALLOWED_ORIGINS);
        $requested = $behavior->{ReturnUrlPolicy::ALLOWED_ORIGINS} ?? $existing;
        unset($behavior->{ReturnUrlPolicy::ALLOWED_ORIGINS});

        $url = $behavior->returnUrl ?? '';
        if (!\is_string($url)) {
            return;
        }

        $origins = \is_string($requested) ? ReturnUrlPolicy::parseAllowedOrigins($requested) : null;
        if (null === $origins) {
            $event->addErrorsToResponse('form', ['behavior' => [ReturnUrlPolicy::ALLOWED_ORIGINS => [
                Freeform::t('Enter one HTTP or HTTPS origin per line, without a path, query string, or fragment.'),
            ]]]);

            return;
        }

        $approval = implode("\n", $origins);
        $isAdmin = PermissionHelper::isAdmin();
        if ($approval !== $existing && !$isAdmin) {
            $event->addErrorsToResponse('form', ['behavior' => ['returnUrl' => [
                Freeform::t('Only admins can change the allowed Return URL origins.'),
            ]]]);

            return;
        }
        if ($url === $record->getStoredReturnUrl() && $approval === $existing) {
            return;
        }

        $configuration = ReturnUrlPolicy::analyze($url);
        if ($configuration['invalid'] || ($configuration['dynamic'] && !$origins)) {
            $showOnOrigins = $isAdmin && $originsVisible && !$configuration['invalid'];
            $message = match (true) {
                $configuration['invalid'] => Freeform::t('Use a site-relative path or an HTTP or HTTPS Return URL without credentials.'),
                $showOnOrigins => Freeform::t('Enter the scheme and hostname of each destination in Allowed Return URL Origins, or use fixed URLs.'),
                $isAdmin => Freeform::t('Select Redirect to URL to approve the websites Twig can redirect to, or type the website address directly.'),
                default => Freeform::t('Type the website address directly in the Return URL, or ask an admin to approve the sites Twig can redirect to.'),
            };
            $field = $showOnOrigins ? ReturnUrlPolicy::ALLOWED_ORIGINS : 'returnUrl';
            $event->addErrorsToResponse('form', ['behavior' => [$field => [$message]]]);

            return;
        }

        $record->setAttribute(ReturnUrlPolicy::ALLOWED_ORIGINS, '' !== $approval ? $approval : null);
        $record->setAttribute(ReturnUrlPolicy::LEGACY_SOURCE, null);
    }

    /**
     * Makes sure a form is created with a unique handle, keeping the form name
     * and handle in sync (e.g. handle "brevoTest1" -> name "Brevo Test 1").
     * Only applies on create. Any form handle duplicate during an update still
     * surface as errors.
     */
    private function setUniqueHandle(\stdClass $payload): void
    {
        $handle = $payload->settings?->general?->handle ?? null;
        if (!$handle) {
            return;
        }

        $name = (string) ($payload->settings?->general?->name ?? '');

        [$name, $handle] = $this->formsService->getUniqueNameAndHandle($name, $handle);

        $payload->settings->general->name = $name;
        if (isset($payload->name)) {
            $payload->name = $name;
        }

        $payload->settings->general->handle = $handle;
        if (isset($payload->handle)) {
            $payload->handle = $handle;
        }
    }
}
