<?php

namespace Solspace\Freeform\Bundles\Form\Limiting;

use CraftCms\Cms\Database\Table;
use Illuminate\Support\Facades\DB;
use Solspace\Freeform\Bundles\Form\Context\Request\EditSubmissionContext;
use Solspace\Freeform\Bundles\Form\Tracking\Cookies;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\FormEventInterface;
use Solspace\Freeform\Events\Forms\BeforeValidateEvent;
use Solspace\Freeform\Events\Forms\FormLoadedEvent;
use Solspace\Freeform\Events\Forms\PersistStateEvent;
use Solspace\Freeform\Events\Forms\ValidationEvent;
use Solspace\Freeform\Fields\Implementations\EmailField;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Helpers\EncryptionHelper;

use function CraftCms\Cms\craftAuth;

class FormLimiting extends FeatureBundle
{
    public const NO_LIMIT = 'no_limit';
    public const NO_LIMIT_LOGGED_IN_USERS_ONLY = 'no_limit_logged_in_users_only';
    public const LIMIT_ONCE_PER_LOGGED_IN_USERS_ONLY = 'limit_once_per_logged_in_user_only';
    public const LIMIT_ONCE_PER_EMAIL = 'limit_once_per_email';
    public const LIMIT_ONCE_PER_USER_OR_COOKIE = 'limit_once_per_user_or_cookie';
    public const LIMIT_ONCE_PER_USER_OR_IP_OR_COOKIE = 'limit_once_per_user_or_ip_or_cookie';

    private array $formCache = [];

    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(FormLoadedEvent::class, [$this, 'handleDuplicateCheck'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(PersistStateEvent::class, [$this, 'handleDuplicateCheck'])
        ;
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(BeforeValidateEvent::class, [$this, 'handleDuplicateCheck'])
        ;
    }

    public function handleDuplicateCheck(FormEventInterface $event): void
    {
        $form = $event->getForm();
        $settings = $form->getSettings();
        $behaviorSettings = $settings->getBehavior();

        $duplicateCheck = $behaviorSettings->duplicateCheck;

        if (DuplicateCheckScope::isEnabled($form)) {
            return;
        }

        $token = EditSubmissionContext::getToken($form);
        if ($token) {
            return;
        }

        if (self::NO_LIMIT === $duplicateCheck) {
            return;
        }

        if (self::NO_LIMIT_LOGGED_IN_USERS_ONLY === $duplicateCheck) {
            $this->limitByLoggedInUsersOnly($event);
        }

        if (self::LIMIT_ONCE_PER_LOGGED_IN_USERS_ONLY === $duplicateCheck) {
            $this->limitBySession($event);
        }

        if (self::LIMIT_ONCE_PER_EMAIL === $duplicateCheck) {
            $this->limitByEmail($event);
        }

        if (self::LIMIT_ONCE_PER_USER_OR_COOKIE === $duplicateCheck) {
            $this->limitByUserId($event);
            $this->limitByCookie($event);
        }

        if (self::LIMIT_ONCE_PER_USER_OR_IP_OR_COOKIE === $duplicateCheck) {
            $this->limitByUserId($event);
            $this->limitByCookie($event);
            $this->limitByIp($event);
        }
    }

    private function limitByLoggedInUsersOnly(FormEventInterface $event): void
    {
        $userId = craftAuth()->id();
        if ($userId) {
            return;
        }

        $this->addMessage($event);
    }

    private function limitByEmail(FormEventInterface $event): void
    {
        if (request()->isCpRequest() || app()->runningInConsole()) {
            return;
        }

        $form = $event->getForm();

        $emailFieldIds = [];
        $emailFieldHandles = [];

        // Get all email fields for the form
        $emailFields = DB::table('freeform_forms_fields as ff')
            ->select(['ff.id', 'ff.metadata'])
            ->where('ff.formId', $form->getId())
            ->where('ff.type', EmailField::class)
            ->get()
            ->map(static fn ($row) => (array) $row)
            ->all()
        ;

        foreach ($emailFields as $emailField) {
            if (empty($emailField['metadata'])) {
                continue;
            }

            $metadata = json_decode($emailField['metadata']);
            if (!$metadata || empty($metadata->handle)) {
                continue;
            }

            $emailFieldIds[] = $emailField['id'];
            $emailFieldHandles[] = $metadata->handle;
        }

        // If no email field IDs or handles, bail
        if (empty($emailFieldIds) || empty($emailFieldHandles)) {
            return;
        }

        // Get all posted email values from request
        $postedEmailValues = [];
        foreach ($emailFieldHandles as $emailFieldHandle) {
            $value = request()->post($emailFieldHandle);
            if (!empty($value)) {
                $postedEmailValues[] = $value;
            }
        }

        // If no posted email values, bail
        if (empty($postedEmailValues)) {
            return;
        }

        // Build up our select clause to grab all email field column values from the submissions table
        $emailFieldColumnNames = [];
        foreach ($emailFields as $index => $emailField) {
            $emailFieldColumnNames[] = 'sc.'.Submission::generateFieldColumnName($emailFieldIds[$index], $emailFieldHandles[$index]);
        }

        // Get all submissions for form
        $submissionsContents = Submission::getContentTableNameStd($form);

        $submissionsQuery = DB::table('freeform_submissions as s')
            ->join('elements as e', 'e.id', '=', 's.id')
            ->join($submissionsContents.' as sc', 'sc.id', '=', 's.id')
            ->select($emailFieldColumnNames)
            ->where('s.isSpam', false)
            ->where('s.formId', $form->getId())
            ->whereNull('e.dateDeleted')
        ;

        // If no submissions for the form, bail
        if (0 === $submissionsQuery->count()) {
            return;
        }

        $encryptionKey = EncryptionHelper::getKey($form->getUid());

        $submissionEmailFieldColumns = $submissionsQuery->get()->map(static fn ($row) => (array) $row)->all();

        foreach ($submissionEmailFieldColumns as $submissionEmailFieldColumn) {
            foreach ($submissionEmailFieldColumn as $submissionEmailFieldValue) {
                if (empty($submissionEmailFieldValue)) {
                    continue;
                }

                // Decrypt if needed
                if (str_starts_with($submissionEmailFieldValue, 'encrypted:')) {
                    $submissionEmailFieldValue = EncryptionHelper::decrypt($encryptionKey, $submissionEmailFieldValue);
                }

                // Check against posted values
                if (\in_array($submissionEmailFieldValue, $postedEmailValues, true)) {
                    $this->addMessage($event);

                    break 2; // Exit both inner loops
                }
            }
        }
    }

    private function limitByCookie(FormEventInterface $event): void
    {
        $name = Cookies::getCookieName($event->getForm());
        $cookie = $_COOKIE[$name] ?? null;

        if ($cookie) {
            $this->addMessage($event);
        }
    }

    private function limitByIp(FormEventInterface $event): void
    {
        if (request()->isCpRequest() || app()->runningInConsole()) {
            return;
        }

        $form = $event->getForm();
        $settings = $form->getSettings();
        $generalSettings = $settings->getGeneral();

        if (!$generalSettings->collectIpAddresses) {
            return;
        }

        $isPosted = DB::table('freeform_submissions as s')
            ->join('elements as e', 'e.id', '=', 's.id')
            ->where('s.isSpam', false)
            ->where('s.formId', $event->getForm()->getId())
            ->where('s.ip', request()->ip())
            ->whereNull('e.dateDeleted')
            ->limit(1)
            ->exists()
        ;

        if ($isPosted) {
            $this->addMessage($event);
        }
    }

    private function limitBySession(FormEventInterface $event): void
    {
        $userId = craftAuth()->id();
        // Sessions table.
        $lastActivity = $userId
            ? (int) DB::table(Table::SESSIONS)
                ->where('user_id', $userId)
                ->orderByDesc('last_activity')
                ->value('last_activity')
            : 0;

        if (!$userId || !$lastActivity) {
            $this->addMessage($event);

            return;
        }

        $form = $event->getForm();

        $isPosted = DB::table('freeform_submissions as s')
            ->join('elements as e', 'e.id', '=', 's.id')
            ->where('s.isSpam', false)
            ->where('s.formId', $form->getId())
            ->where('s.userId', $userId)
            ->whereNull('e.dateDeleted')
            ->limit(1)
            ->exists()
        ;

        // Craft 6 session lifetime is minutes; legacy userSessionDuration was seconds.
        $userSessionDuration = (int) config('session.lifetime', 120) * 60;

        if ($isPosted && (now()->getTimestamp() - $lastActivity) <= $userSessionDuration) {
            $this->addMessage($event);
        }
    }

    private function limitByUserId(FormEventInterface $event): void
    {
        $userId = craftAuth()->id();
        if (!$userId) {
            return;
        }

        $isPosted = DB::table('freeform_submissions as s')
            ->join('elements as e', 'e.id', '=', 's.id')
            ->where('s.isSpam', false)
            ->where('s.formId', $event->getForm()->getId())
            ->where('s.userId', $userId)
            ->whereNull('e.dateDeleted')
            ->limit(1)
            ->exists()
        ;
        if ($isPosted) {
            $this->addMessage($event);
        }
    }

    private function addMessage(FormEventInterface $event): void
    {
        $form = $event->getForm();
        $formId = $form->getId();

        // Triggered during from validation
        if ($event instanceof ValidationEvent) {
            if (\in_array($formId, $this->formCache, true)) {
                return;
            }

            $form->addError(Freeform::t("Sorry, you've already submitted this form."));

            $this->formCache[] = $formId;
        }

        $form->setDuplicate(true);
    }
}
