<?php

namespace Solspace\Freeform\Library\Activity;

/** The catalog and bounded diagnostic envelope define the storage allowlist. */
class ActivityPolicy
{
    public const MODES = ['minimal', 'standard', 'detailed', 'custom'];

    public const CATEGORY_LABELS = ['system' => 'System', 'submissions' => 'Submissions', 'spam' => 'Spam', 'email' => 'Email', 'integrations' => 'Integrations', 'forms' => 'Forms'];
    public const LEVEL_LABELS = ['error' => 'Error', 'warning' => 'Warning', 'notice' => 'Notice', 'success' => 'Success', 'info' => 'Information'];

    public const EVENTS = [
        'error' => ['Errors', 'System error', 'Freeform reported an error. Review related events, the affected configuration, and any sanitized technical details.', 'error', 'system'],
        'warning' => ['Warnings', 'Operational warning', 'Freeform reported a warning. Review related events, the affected configuration, and any sanitized technical details.', 'warning', 'system'],
        'submission' => ['Saved submissions', 'Submission saved', 'The submission was saved in Freeform.', 'success', 'submissions'],
        'validation' => ['Failed validation', 'Validation failed', 'A form submission attempt did not pass validation. Field values and validation messages are not recorded.', 'notice', 'submissions'],
        'spam' => ['Spam outcomes', 'Submission flagged as spam', 'Spam protection flagged this submission or submission attempt.', 'notice', 'spam'],
        'email-error' => ['Email failures', 'Email failed', 'Email processing reported a failure. Review related email events, email configuration, and mail transport settings.', 'error', 'email'],
        'email-sent' => ['Email handoffs', 'Email accepted by mail transport', 'The mail transport accepted the email. Inbox delivery has not been confirmed.', 'success', 'email'],
        'email-skipped' => ['Cancelled emails', 'Notification cancelled', 'A notification was cancelled before reaching the mail transport.', 'info', 'email'],
        'email-resend-requested' => ['Manual notification resends', 'Manual notification resend requested', 'Someone requested a resend of this submission’s configured notifications. See related email events for outcomes.', 'info', 'email'],
        'integration-error' => ['Integration failures', 'Integration failed', 'An integration reported a failure. Review its connection settings, field mapping, and related processing events.', 'error', 'integrations'],
        'integration-recovered' => ['Integration recoveries', 'Integration connection recovered', 'A fresh connection check passed after an earlier failure.', 'success', 'integrations'],
        'ai-model-replaced' => ['AI model replacements', 'Retiring AI model replaced', 'A replacement model was saved and the retirement notice cleared.', 'success', 'integrations'],
        'integration-response' => ['Integration responses', 'Integration responded', 'An integration returned a non-error HTTP response. A successful HTTP response does not necessarily confirm that the external action completed.', 'info', 'integrations'],
        'integration-started' => ['Integration attempts', 'Integration processing started', 'Freeform started processing this integration attempt.', 'info', 'integrations'],
        'integration-finished' => ['Completed integration processing', 'Integration processing finished', 'The integration returned without an uncaught exception. Review related steps and responses. This does not confirm that the external action completed.', 'info', 'integrations'],
        'integration-skipped' => ['Skipped integration steps', 'Integration step skipped', 'An integration step did not run. Other configured steps may still run.', 'info', 'integrations'],
        'integration-action' => ['Reported integration actions', 'Integration action reported', 'The integration reported a record or subscription action. Each action type is recorded once per processing attempt.', 'info', 'integrations'],
        'form-change' => ['Form saves', 'Form saved', 'The form settings were saved. Change counts are shown when available. Setting values and user details are excluded.', 'info', 'forms'],
    ];

    public const FORM_CHANGE_LABELS = [
        'fieldsAdded' => 'Fields added', 'fieldsUpdated' => 'Fields updated', 'fieldsRemoved' => 'Fields removed',
        'pagesAdded' => 'Pages added', 'pagesUpdated' => 'Pages updated', 'pagesRemoved' => 'Pages removed',
        'notificationsAdded' => 'Notifications added', 'notificationsUpdated' => 'Notifications updated', 'notificationsRemoved' => 'Notifications removed',
        'integrationsAdded' => 'Integrations added', 'integrationsUpdated' => 'Integrations updated', 'integrationsRemoved' => 'Integrations removed',
        'formSettingsChanged' => 'Form settings changed',
    ];

    public static function options(string $mode, array $custom = []): array
    {
        $standard = [
            'error', 'warning', 'submission', 'spam',
            'email-error', 'email-sent', 'email-skipped', 'email-resend-requested',
            'integration-error', 'integration-recovered', 'ai-model-replaced', 'integration-skipped', 'integration-action',
        ];
        $enabled = match ($mode) {
            'standard' => $standard,
            'detailed' => array_keys(self::EVENTS),
            'custom' => [] === $custom ? $standard : array_keys(array_filter($custom, static fn ($value) => \in_array($value, [true, 1, '1', 'true'], true))),
            default => ['error', 'email-error', 'integration-error', 'integration-recovered'],
        };

        if ('custom' === $mode && !isset($custom['integration-recovered']) && \in_array('integration-error', $enabled, true)) {
            $enabled[] = 'integration-recovered';
        }

        return array_replace(
            array_fill_keys(array_keys(self::EVENTS), false),
            array_fill_keys(array_intersect($enabled, array_keys(self::EVENTS)), true),
        );
    }

    public static function metadata(array $metadata, ?string $event = null): array
    {
        $clean = [];
        // Record operational facts with explicit allowlists, even in Detailed mode.
        foreach (['httpStatus', 'notificationId', 'integrationId', 'siteId', 'errorCount', 'attempt', 'operationId', 'emailType', 'summaryIncomplete', 'reasonCode', 'mailStage', 'mailComponent', 'twigLine', 'spamChecks', 'durationMs', 'elapsedMs', ...array_keys(self::FORM_CHANGE_LABELS)] as $key) {
            $value = $metadata[$key] ?? null;
            if (\is_int($value) && $value > 0 && $value <= 2147483647) {
                $clean[$key] = $value;
            }
        }

        $failedSince = $metadata['failedSince'] ?? null;
        if (\is_int($failedSince) && $failedSince > 0 && $failedSince <= 253402300799) {
            $clean['failedSince'] = $failedSince;
        }

        if ('ai-model-replaced' === $event) {
            foreach (['previousModel', 'replacementModel'] as $key) {
                $model = $metadata[$key] ?? null;
                if (\is_string($model) && preg_match('/^(?:ft:)?(?:gpt-|chatgpt-|claude-|o[1-9]$|o[1-9]-)[a-z0-9_.:-]{0,150}$/iD', $model)) {
                    $clean[$key] = $model;
                }
            }
        }

        if (isset($clean['reasonCode']) && !isset(ActivityContext::REASONS[$clean['reasonCode']])) {
            unset($clean['reasonCode']);
        }

        if (isset($clean['mailStage']) && !\in_array($clean['mailStage'], ActivityContext::MAIL_STAGES, true)) {
            unset($clean['mailStage']);
        }
        if (isset($clean['mailComponent']) && !isset(ActivityContext::MAIL_COMPONENTS[$clean['mailComponent']])) {
            unset($clean['mailComponent']);
        }
        if (isset($clean['spamChecks']) && ($clean['spamChecks'] & ~SpamChecks::ALL)) {
            unset($clean['spamChecks']);
        }
        if (isset($clean['emailType']) && !\in_array($clean['emailType'], [1, 2, 3], true)) {
            unset($clean['emailType']);
        }
        if ($diagnostics = ActivityDiagnostics::clean($metadata['diagnostics'] ?? null)) {
            $clean['diagnostics'] = $diagnostics;
        }

        return $clean;
    }
}
