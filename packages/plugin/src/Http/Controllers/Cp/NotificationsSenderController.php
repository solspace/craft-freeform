<?php

namespace Solspace\Freeform\Http\Controllers\Cp;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Solspace\Freeform\Bundles\Notifications\Providers\AdditionalNotificationRecipientsProvider;
use Solspace\Freeform\Bundles\Notifications\Providers\NotificationLoggerProvider;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Http\Controllers\Concerns\ReadsRequestBody;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Http\Controllers\Cp\Concerns\RendersCpTemplates;
use Solspace\Freeform\Library\DataObjects\NotificationTemplate;
use Solspace\Freeform\Library\Helpers\StringHelper;
use Solspace\Freeform\Notifications\Components\Recipients\RecipientCollection;
use Solspace\Freeform\Services\MailerService;
use Solspace\Freeform\Services\NotificationsService;
use Solspace\Freeform\Services\SubmissionsService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Native Craft 6 CP: send-additional-notification dialogue + send.
 *
 * Port of Yii `notifications/SenderController`. Used by submission index tools via
 * `freeform/notifications/send-notification(-dialogue)`.
 */
final class NotificationsSenderController
{
    use ReadsRequestBody;
    use RendersCpTemplates;
    use RespondsWithSerializedJson;

    public function __construct(
        private readonly NotificationsService $notifications,
        private readonly SubmissionsService $submissions,
        private readonly MailerService $mailer,
        private readonly AdditionalNotificationRecipientsProvider $recipients,
        private readonly NotificationLoggerProvider $loggers,
    ) {}

    public function dialogue(Request $request): Response
    {
        $templates = ['' => '---'];
        foreach ($this->notifications->getAllNotifications() as $id => $notification) {
            $templates[$id] = $notification->name;
        }

        $submissions = $this->selectedSubmissions($request);
        $choices = [];
        foreach ($submissions as $submission) {
            $form = $submission->getForm();
            if (!$form) {
                continue;
            }
            $form->valuesFromSubmission($submission);
            foreach ($this->recipients->getChoices($form) as $key => $choice) {
                $choices[$key] ??= ['email' => $choice['email'], 'sources' => [], 'templates' => [], 'count' => 0, 'configuredCount' => 0];
                ++$choices[$key]['count'];
                $choices[$key]['configuredCount'] += $choice['configuredCount'];
                $choices[$key]['sources'] = array_values(array_unique(array_merge($choices[$key]['sources'], $choice['sources']), \SORT_REGULAR));
                $choices[$key]['templates'] = array_values(array_unique(array_merge($choices[$key]['templates'], $choice['configuredTemplates'])));
            }
        }

        return $this->renderCpTemplate(
            'freeform/_components/modals/send_additional_notification',
            ['templates' => $templates, 'recipients' => $choices, 'submissionCount' => \count($submissions)],
        );
    }

    public function send(Request $request): JsonResponse
    {
        $post = $this->body($request);
        if ([] === $post) {
            $post = $request->all();
        }

        $mode = $post['templateMode'] ?? 'custom';
        if (!\in_array($mode, ['custom', 'configured'], true)) {
            throw new BadRequestHttpException('Invalid template mode');
        }
        $template = $post['template'] ?? '';
        $emails = $post['emails'] ?? '';
        $selectedEmails = $post['selectedEmails'] ?? [];
        if (!\is_string($emails) || !\is_array($selectedEmails) || !\is_string($template)) {
            throw new BadRequestHttpException('Invalid email addresses');
        }
        $emails = StringHelper::extractSeparatedValues($emails);
        foreach (array_merge($emails, $selectedEmails) as $email) {
            if (!\is_string($email) || !filter_var($email, \FILTER_VALIDATE_EMAIL)) {
                throw new BadRequestHttpException('Invalid email address');
            }
        }
        if (!$template && ('custom' === $mode || $emails)) {
            return $this->jsonPayload('Please select a template', 400);
        }

        $submissions = $this->selectedSubmissions($request, $post);
        $notificationsBySubmission = [];
        foreach ($submissions as $submission) {
            $form = $submission->getForm();
            if (!$form) {
                continue;
            }
            $form->valuesFromSubmission($submission);
            $notifications = 'configured' === $mode
                ? $this->recipients->getSelectedConfiguredNotifications($form, $selectedEmails)
                : [];
            $recipients = $this->recipients->getSelectedRecipients($form, 'custom' === $mode ? $selectedEmails : [], $emails);
            if ($recipients->count()) {
                $record = $this->notifications->requireNotification($form, $template, 'Send notification from CP Submissions Index page');
                if (!$record) {
                    throw new BadRequestHttpException('The selected template is no longer available');
                }
                $customTemplate = NotificationTemplate::fromRecord($record);
                $alreadyIncluded = [];
                foreach ($notifications as $notification) {
                    if ((string) $notification['template']->getId() === (string) $customTemplate->getId()) {
                        foreach ($notification['recipients']->emailsToArray() as $email) {
                            $alreadyIncluded[strtolower($email)] = true;
                        }
                    }
                }
                $uniqueEmails = array_filter($recipients->emailsToArray(), static fn (string $email) => !isset($alreadyIncluded[strtolower($email)]));
                if ($uniqueEmails) {
                    $notifications[] = ['recipients' => RecipientCollection::fromArray($uniqueEmails), 'template' => $customTemplate, 'notification' => null];
                }
            }
            if ($notifications) {
                $notificationsBySubmission[$submission->id] = $notifications;
            }
        }

        if (!$notificationsBySubmission) {
            return $this->jsonPayload('No emails specified', 400);
        }

        $sent = 0;
        foreach ($submissions as $submission) {
            $notifications = $notificationsBySubmission[$submission->id] ?? [];
            if (!$notifications) {
                continue;
            }

            $form = $submission->getForm();
            $form->valuesFromSubmission($submission);

            foreach ($notifications as $notification) {
                $logger = $this->loggers->getLogger($notification['notification'] ?? $notification['template'], $form);
                $sent += $this->mailer->sendEmail(
                    $form,
                    $notification['recipients'],
                    $notification['template'],
                    $submission,
                    [],
                    $logger,
                    $notification['notification'],
                );
            }
        }

        return $sent ? $this->jsonPayload(true) : $this->jsonPayload(Freeform::t('No notifications were sent. Review the Freeform logs for details.'), 422);
    }

    /**
     * @param null|array<string, mixed> $post
     *
     * @return Submission[]
     */
    private function selectedSubmissions(Request $request, ?array $post = null): array
    {
        $ids = $post['submissionIds'] ?? $request->input('submissionIds', []);
        if (!\is_array($ids)) {
            throw new BadRequestHttpException('Invalid submission IDs');
        }

        $submissions = [];
        foreach ($ids as $id) {
            if (!\is_scalar($id) || !ctype_digit((string) $id)) {
                throw new BadRequestHttpException('Invalid submission ID');
            }
            $submission = $this->submissions->getSubmissionById((int) $id);
            if (!$submission) {
                continue;
            }
            if (!$submission->getIsEditable()) {
                throw new AccessDeniedHttpException('User is not permitted to send notifications for this submission');
            }
            $submissions[$submission->id] = $submission;
        }

        return $submissions;
    }
}
