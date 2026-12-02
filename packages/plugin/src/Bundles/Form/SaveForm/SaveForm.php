<?php

namespace Solspace\Freeform\Bundles\Form\SaveForm;

use Carbon\Carbon;
use CraftCms\Cms\Support\Url;
use Illuminate\Support\Facades\Schema;
use Solspace\Freeform\Bundles\Form\Context\Session\Bag\SessionBag;
use Solspace\Freeform\Bundles\Form\SaveForm\Actions\SaveFormAction;
use Solspace\Freeform\Bundles\Form\SaveForm\Events\SavedFormsPurgedEvent;
use Solspace\Freeform\Bundles\Form\SaveForm\Events\SaveFormEvent;
use Solspace\Freeform\Bundles\Notifications\Providers\NotificationLoggerProvider;
use Solspace\Freeform\Events\Forms\AfterHandleRequestEvent;
use Solspace\Freeform\Events\Forms\HandleRequestEvent;
use Solspace\Freeform\Fields\Implementations\EmailField;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Activity\ActivityContext;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\CryptoHelper;
use Solspace\Freeform\Library\Helpers\EncryptionHelper;
use Solspace\Freeform\Library\Helpers\SecurityHelper;
use Solspace\Freeform\Library\Logging\FreeformLogger;
use Solspace\Freeform\Models\Eloquent\SavedFormRepository;
use Solspace\Freeform\Models\Settings;
use Solspace\Freeform\Records\SavedFormRecord;

use function CraftCms\Cms\renderString;

class SaveForm extends FeatureBundle
{
    public const SAVE_ACTION = 'save';

    /**
     * @deprecated 6.0.0 Listen for {@see SaveFormEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_SAVE_FORM = 'save-form';

    /**
     * @deprecated 6.0.0 Listen for {@see SavedFormsPurgedEvent} via {@see FreeformDispatcher}
     */
    public const EVENT_AFTER_PURGE_SAVED_FORMS = 'after-purge-saved-forms';

    public const CLEANUP_CACHE_KEY = 'save-and-continue-cleanup';
    public const CLEANUP_CACHE_TTL = 60 * 60; // 1 hour

    public function __construct(
        private NotificationLoggerProvider $notificationLoggerProvider,
        ?FreeformDispatcher $dispatcher = null,
    ) {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(AfterHandleRequestEvent::class, [$this, 'handleSave'])
        ;

        // Let custom modules/plugins register cleanup listeners before the first purge.
        app()->booted(fn () => $this->cleanup());
    }

    public static function getPriority(): int
    {
        return 900;
    }

    public static function getEncryptionKey(string $key): string
    {
        return $key.(SecurityHelper::getSecurityKey() ?? '');
    }

    public function handleSave(HandleRequestEvent $event): void
    {
        if (app()->runningInConsole()) {
            return;
        }

        $isSavingForm = self::SAVE_ACTION === $event->getRequest()->post(Form::ACTION_KEY);
        if (!$isSavingForm) {
            return;
        }

        $form = $event->getForm();
        if (\count($form->getErrors()) || $form->isMarkedAsSpam()) {
            return;
        }

        $isLoaded = SaveFormsHelper::isLoaded($form);
        [$key, $token] = SaveFormsHelper::getTokens($form);

        $record = null;
        if ($isLoaded && $token && $key) {
            $record = SavedFormRecord::findOne(['token' => $token]);
        }

        if (!$record) {
            $token = CryptoHelper::getUniqueToken();
            $key = CryptoHelper::getUniqueToken(25);
        }

        if (!$this->checkEmailField($form)) {
            return;
        }

        $form
            ->getProperties()
            ->remove(SaveFormsHelper::BAG_KEY_SAVED_SESSION)
            ->remove(SaveFormsHelper::BAG_KEY_LOADED)
        ;

        app(FreeformDispatcher::class)->dispatch(new SaveFormEvent($form));

        $bag = new SessionBag($form->getId(), $form->getProperties()->toArray(), $form->getAttributes()->toArray());
        $encryptionKey = $this->getEncryptionKey($key);

        $serialized = json_encode($bag);
        $payload = EncryptionHelper::encryptByKey($encryptionKey, $serialized);

        session()->start();
        $sessionId = session()->getId();

        if (!$record) {
            $record = new SavedFormRecord();
            $record->formId = $form->getId();
            $record->token = $token;
        }

        $record->sessionId = $sessionId;
        $record->payload = $payload;

        if (SavedFormRepository::isAvailable()) {
            $row = (new SavedFormRepository())->upsertByToken((string) $record->token, [
                'sessionId' => $record->sessionId,
                'formId' => (int) $record->formId,
                'payload' => $record->payload,
            ]);
            SavedFormRecord::hydrateFromRow($record, $row);
        } else {
            $record->save();
        }

        $this->cleanupForSession($sessionId);
        $this->sendNotification($form, $token, $key);
        $this->redirectRequest($event, $form, $token, $key);

        $event->isValid = false;
    }

    /**
     * Checks and validates the email field of the currently posted page
     * If an email field is set up and is required, it has to be filled out or the form won't save
     * If it's not set, or isn't set to be required, the check passes.
     */
    private function checkEmailField(Form $form): bool
    {
        /** @var EmailField $emailField */
        $emailField = $form->get($form->getCurrentPage()->getButtons()->getEmailField());
        if (!$emailField) {
            return true;
        }

        $isRequired = $emailField->isRequired();
        $recipients = $emailField->getRecipients();

        if ($isRequired && !$recipients->count()) {
            return false;
        }

        return true;
    }

    private function sendNotification(Form $form, string $token, string $key): void
    {
        $mailer = Freeform::getInstance()->mailer;

        $pageButtons = $form->getCurrentPage()->getButtons();

        /** @var EmailField $emailField */
        $emailField = $form->get($pageButtons->getEmailField());
        $notification = $pageButtons->getNotificationTemplate();
        if (!$emailField || !$notification) {
            return;
        }

        $logger = $this->notificationLoggerProvider->getLogger($notification, $form);

        $recipients = $mailer->processRecipients($emailField->getRecipients(), $form);
        if (empty($recipients)) {
            $logger->warning('No recipients found', ['form' => $form->getHandle(), 'context' => 'Saving Form on front-end', 'activityReason' => ActivityContext::MAIL_NO_RECIPIENTS, 'activityFormId' => $form->getId()]);

            return;
        }

        try {
            $variables = $mailer->compileTwigVariables($form, $notification, $form->getSubmission());
            $variables = array_merge($variables, [
                'dateCreated' => new Carbon(),
                'form' => $form,
                'token' => $token,
                'key' => $key,
            ]);

            $message = $mailer->compileMessage($notification, $variables, $logger);

            $message->setTo($recipients);

            $logger->info('Sending "Save Form" notification', ['form' => $form->getHandle(), 'recipients' => $recipients]);

            $message->send();
        } catch (\Exception $exception) {
            Freeform::getInstance()->logger->getLogger(FreeformLogger::EMAIL_NOTIFICATION)->warning(
                $exception->getMessage(),
                ['form' => $form->getHandle(), 'context' => 'saving form', 'recipients' => $recipients]
            );
        }
    }

    private function redirectRequest(HandleRequestEvent $event, Form $form, string $token, string $key): void
    {
        $returnUrl = $form->getProperties()->get(SaveFormsHelper::BAG_REDIRECT, '');
        if (empty($returnUrl)) {
            $returnUrl = $form->getCurrentPage()->getButtons()->getSaveRedirectUrl();
            if (empty($returnUrl)) {
                $currentUrl = request()->url();
                $returnUrl = Url::url($currentUrl, ['session-token' => '{token}', 'key' => '{key}']);
            }
        }

        $variables = [
            'form' => $form,
            'token' => $token,
            'key' => $key,
        ];

        $returnUrl = renderString($returnUrl, $variables);

        if ($event->getRequest()->ajax()) {
            $form->addAction(
                new SaveFormAction([
                    SaveFormsHelper::PROPERTY_TOKEN => $token,
                    SaveFormsHelper::PROPERTY_KEY => $key,
                    SaveFormsHelper::PROPERTY_URL => $returnUrl,
                ])
            );
        } else {
            redirect($returnUrl)->send();
        }
    }

    private function cleanupForSession($sessionId): void
    {
        if (!$sessionId) {
            return;
        }

        $settingsModel = Freeform::getInstance()->settings->getSettingsModel();

        $limit = $settingsModel->saveFormSessionLimit;
        if ($limit <= 0) {
            return;
        }

        (new SavedFormCleanup())->purgeForSession($sessionId, (int) $limit);
    }

    private function cleanup(): void
    {
        if (Freeform::isLocked(self::CLEANUP_CACHE_KEY, self::CLEANUP_CACHE_TTL)) {
            return;
        }

        if (!Schema::hasTable('freeform_saved_forms')) {
            return;
        }

        $ttl = (int) Freeform::getInstance()->settings->getSettingsModel()->saveFormTtl;
        if ($ttl <= 0) {
            $ttl = Settings::SAVE_FORM_TTL;
        }

        $expirationTime = new Carbon("now -{$ttl} day", 'UTC');

        (new SavedFormCleanup())->purgeExpired($expirationTime, $ttl);
    }
}
