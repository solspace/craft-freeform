<?php

namespace Solspace\Freeform\Library\Activity;

use craft\db\Query;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Records\Form\FormNotificationRecord;
use Solspace\Freeform\Records\IntegrationRecord;
use yii\db\Expression;

/** One presentation contract for persisted Activity and illustrative settings examples. */
class ActivityPresentation
{
    private array $integrationNames = [];
    private array $notificationNames = [];
    private array $resolvedIntegrations = [];
    private array $resolvedNotifications = [];

    public function presentEvents(array $rows): array
    {
        $this->loadContextNames($rows);

        return array_map(fn (array $row) => self::present($row, [], $this->integrationNames, $this->notificationNames), $rows);
    }

    public static function present(array $row, array $forms = [], array $integrations = [], array $notifications = []): array
    {
        $definition = ActivityPolicy::EVENTS[$row['event']] ?? ActivityPolicy::EVENTS['error'];
        $decoded = \is_array($row['metadata'] ?? null) ? $row['metadata'] : json_decode($row['metadata'] ?? '{}', true);
        $metadata = ActivityPolicy::metadata(\is_array($decoded) ? $decoded : [], $row['event']);
        $reason = $metadata['reasonCode'] ?? ('integration-error' === $row['event'] ? ActivityContext::httpReason($metadata['httpStatus'] ?? 0) : null);
        $diagnostic = null !== $reason ? (ActivityContext::REASONS[$reason] ?? null) : null;
        $row['title'] = Freeform::t($diagnostic[0] ?? $definition[1]);
        $row['description'] = Freeform::t($diagnostic[1] ?? $definition[2]);
        $row['metadata'] = $metadata;
        $row['dateCreated'] = $row['dateCreated'] instanceof \DateTimeInterface ? $row['dateCreated'] : new \DateTimeImmutable($row['dateCreated'], new \DateTimeZone('UTC'));
        $row['recordedAt'] = $row['dateCreated']->format(\DATE_ATOM);
        $row['level'] = $definition[3];
        $row['category'] = $definition[4];
        $row['actionable'] = 'error' === $row['level'] || ('warning' === $row['level'] && 'system' === $row['category']);
        $row['isResolved'] ??= !empty($row['resolvedAt']);
        $row['context'] = [];
        $row['changes'] = [];
        $row['previewFacts'] = [];
        if (!empty($row['formId'])) {
            $id = (int) $row['formId'];
            $row['previewFacts'][] = ($forms[$id] ?? Freeform::t('Form')).' #'.$id;
        }
        if (!empty($row['submissionId'])) {
            $row['previewFacts'][] = Freeform::t('Submission').' #'.$row['submissionId'];
        }
        if ($diagnostic) {
            $row['context'][Freeform::t('Operation')] = Freeform::t($diagnostic[2]);
        }
        if (isset($metadata['mailStage'])) {
            $row['context'][Freeform::t('Operation')] = Freeform::t(ActivityContext::REASONS[$metadata['mailStage']][2]);
        }
        if (isset($metadata['mailComponent'])) {
            $row['context'][Freeform::t('Template component')] = Freeform::t(ActivityContext::MAIL_COMPONENTS[$metadata['mailComponent']]);
        }
        if (isset($metadata['twigLine'])) {
            $row['context'][Freeform::t('Twig line')] = $metadata['twigLine'];
        }
        if ('email-error' === $row['event']
            && \in_array($reason, [ActivityContext::MAIL_REJECTED, ActivityContext::MAIL_SEND_EXCEPTION, ActivityContext::MAIL_TRANSPORT_AUTH], true)
            && !empty($metadata['diagnostics']['message'])) {
            $row['context'][Freeform::t('Reason')] = $metadata['diagnostics']['message'];
        }
        if (isset($metadata['integrationId'])) {
            $id = $metadata['integrationId'];
            $name = $integrations[$id] ?? null;
            $row['context'][Freeform::t('Integration')] = ($name ?: Freeform::t('Integration')).' #'.$id;
            if ($name) {
                $row['title'] = $name.' · '.$row['title'];
            }
        }
        if (isset($metadata['notificationId'])) {
            $id = $metadata['notificationId'];
            $row['context'][Freeform::t('Notification')] = ($notifications[$id] ?? Freeform::t('Notification')).' #'.$id;
        }
        if ('spam' === $row['event'] && isset($metadata['spamChecks'])) {
            $labels = array_map([Freeform::class, 't'], SpamChecks::labels($metadata['spamChecks']));
            if ($labels) {
                $row['context'][Freeform::t('Flagged by')] = implode(', ', $labels);
            }
        }
        if (isset($metadata['emailType'])) {
            $row['context'][Freeform::t('Email type')] = Freeform::t([1 => 'Form notification', 2 => 'Digest email', 3 => 'Export notification'][$metadata['emailType']]);
        }
        foreach (['httpStatus' => 'HTTP status', 'attempt' => 'Attempt', 'operationId' => 'Processing ID', 'errorCount' => 'Error count', 'siteId' => 'Site ID'] as $key => $label) {
            if (isset($metadata[$key])) {
                $row['context'][Freeform::t($label)] = $metadata[$key];
            }
        }
        foreach (['previousModel' => 'Previous model', 'replacementModel' => 'Replacement model'] as $key => $label) {
            if (isset($metadata[$key])) {
                $row['context'][Freeform::t($label)] = $metadata[$key];
            }
        }
        foreach (['durationMs' => 'Processing time', 'elapsedMs' => 'Elapsed to response'] as $key => $label) {
            if (isset($metadata[$key])) {
                $row['context'][Freeform::t($label)] = $metadata[$key].' ms';
            }
        }
        foreach ($row['context'] as $label => $value) {
            $row['previewFacts'][] = $label.': '.$value;
        }
        if ('form-change' === $row['event']) {
            foreach (ActivityPolicy::FORM_CHANGE_LABELS as $key => $label) {
                if (isset($metadata[$key])) {
                    $value = 'formSettingsChanged' === $key ? Freeform::t('Yes') : $metadata[$key];
                    $row['changes'][Freeform::t($label)] = $value;
                    $row['previewFacts'][] = Freeform::t($label).': '.$value;
                }
            }
        }

        return $row;
    }

    /** Resolve current labels in bounded batches; names and notification payloads are not stored. */
    private function loadContextNames(array $rows): void
    {
        $integrations = $notifications = [];
        foreach ($rows as $row) {
            $metadata = \is_array($row['metadata'] ?? null) ? $row['metadata'] : json_decode($row['metadata'] ?? '{}', true);
            $metadata = ActivityPolicy::metadata(\is_array($metadata) ? $metadata : []);
            if (isset($metadata['integrationId']) && !isset($this->resolvedIntegrations[$metadata['integrationId']])) {
                $integrations[] = $metadata['integrationId'];
            }
            if (isset($metadata['notificationId']) && !isset($this->resolvedNotifications[$metadata['notificationId']])) {
                $notifications[] = $metadata['notificationId'];
            }
        }
        foreach ($integrations as $id) {
            $this->resolvedIntegrations[$id] = true;
        }
        foreach ($notifications as $id) {
            $this->resolvedNotifications[$id] = true;
        }

        try {
            if ($integrations) {
                $this->integrationNames += (new Query())->select(['name' => new Expression('SUBSTRING([[name]], 1, 160)')])->from(IntegrationRecord::TABLE)->where(['id' => array_unique($integrations)])->indexBy('id')->column();
            }
        } catch (\Throwable) {
            // IDs remain useful if the optional name lookup is unavailable.
        }

        try {
            if ($notifications) {
                $name = 'pgsql' === \Craft::$app->getDb()->getDriverName()
                    ? new Expression("SUBSTRING(CAST([[metadata]] AS JSONB)->>'name', 1, 160)")
                    : new Expression("SUBSTRING(JSON_UNQUOTE(JSON_EXTRACT([[metadata]], '$.name')), 1, 160)");
                $names = (new Query())->select(['id', 'name' => $name])->from(FormNotificationRecord::TABLE)->where(['id' => array_unique($notifications)])->all();
                foreach ($names as $record) {
                    if (\is_string($record['name']) && '' !== trim($record['name'])) {
                        $this->notificationNames[(int) $record['id']] = $record['name'];
                    }
                }
            }
        } catch (\Throwable) {
            // Fetch only the display label, never recipient/template configuration into this page.
        }
    }
}
