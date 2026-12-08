<?php

namespace Solspace\Freeform\Bundles\Persistence;

use Solspace\Freeform\Bundles\Attributes\Form\SettingsProvider;
use Solspace\Freeform\Bundles\Form\Limiting\FormSchedule;
use Solspace\Freeform\Bundles\Form\Limiting\SubmissionLimit;
use Solspace\Freeform\controllers\api\FormsController;
use Solspace\Freeform\Events\Forms\PersistFormEvent;
use Solspace\Freeform\Form\Types\Regular;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Exceptions\Api\ApiException;
use Solspace\Freeform\Library\Exceptions\Api\ErrorCollection;
use Solspace\Freeform\Library\FileUploads\UploadVolumePolicy;
use Solspace\Freeform\Library\Helpers\JsonHelper;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Records\FormRecord;
use Solspace\Freeform\Services\FormsService;
use Solspace\Freeform\Services\Headless\HeadlessAccessService;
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
        $uploadErrors = $this->uploadVolumePolicy->validatePayload($event->getPayload());
        if ($uploadErrors) {
            $event->addErrorsToResponse('fields', $uploadErrors);

            return;
        }
        $payload = $event->getPayload()->form;

        $record->name = $payload->settings?->general?->name ?? null;
        $record->handle = $payload?->settings?->general?->handle ?? null;

        $metadata = $this->getValidatedMetadata($payload, $event);
        $this->protectHeadlessAccess($record, $metadata['general'] ??= new \stdClass(), $event);
        $limitErrors = array_merge(
            FormSchedule::validateSettings($metadata['behavior'] ?? new \stdClass()),
            SubmissionLimit::validateSettings($metadata['behavior'] ?? new \stdClass(), $metadata['general']->storeData ?? true),
        );
        if ($limitErrors) {
            $event->addErrorsToResponse('form', ['behavior' => $limitErrors]);
        }
        $record->replaceSettingsMetadata($metadata);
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
