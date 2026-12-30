<?php

/**
 * Freeform for Craft CMS.
 *
 * @author        Solspace, Inc.
 * @copyright     Copyright (c) 2008-2026, Solspace, Inc.
 *
 * @see           https://docs.solspace.com/craft/freeform
 *
 * @license       https://docs.solspace.com/license-agreement
 */

namespace Solspace\Freeform\Records;

use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\DataObjects\NotificationTemplate;
use Solspace\Freeform\Library\Helpers\TwigHelper;
use Solspace\Freeform\Library\Persistence\Record;

/**
 * @property int    $id
 * @property int    $formId
 * @property int    $wrapperId
 * @property string $pdfTemplateIds
 * @property string $name
 * @property string $handle
 * @property string $description
 * @property string $fromName
 * @property string $fromEmail
 * @property string $replyToName
 * @property string $replyToEmail
 * @property bool   $includeAttachments
 * @property string $subject
 * @property string $bodyHtml
 * @property string $bodyText
 * @property int    $sortOrder
 * @property string $cc
 * @property string $bcc
 * @property string $presetAssets
 * @property bool   $autoText
 */
class NotificationTemplateRecord extends Record
{
    public const TABLE = '{{%freeform_notification_templates}}';

    public ?string $filepath = null;

    public static function tableName(): string
    {
        return self::TABLE;
    }

    /**
     * Builds a persisted (not-new) record from a plain DB row, exactly as `ActiveQuery::populate()` would — used by
     * the Craft 6 Eloquent read path so consumers keep getting the same record API.
     *
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        $record = static::instantiate($row);
        static::populateRecord($record, $row);
        $record->afterFind();

        return $record;
    }

    public static function create(): self
    {
        $settingsModel = Freeform::getInstance()->settings->getSettingsModel();

        $record = new self();
        $record->fromEmail = $settingsModel->defaultFromEmail ?: '{{ general.systemEmail }}';
        $record->fromName = $settingsModel->defaultFromName ?: '{{ general.systemName }}';
        $record->subject = 'New submission on your {{ form.name }} form';
        $record->autoText = true;
        $record->bodyHtml = <<<'EOT'
            <p>Submitted on: {{ dateCreated|date('l, F j, Y \\a\\t g:ia') }}</p>
            <ul>
            {% for field in allFields %}
                <li>{{ field.label }}: {{ field.valueAsString }}</li>
            {% endfor %}
            </ul>
            EOT;
        $record->bodyText = <<<'EOT'
            Submitted on: {{ dateCreated|date('l, F j, Y \\a\\t g:ia') }}

            {% for field in allFields %}
             - {{ field.label }}: {{ field.valueAsString }}
            {% endfor %}
            EOT;

        return $record;
    }

    public static function createFormSpecific(): self
    {
        $record = self::create();
        $record->bodyText = '';
        $record->bodyHtml = <<<'EOT'
            <p>Submitted on: {{ submission.dateCreated.format('F j, Y') }}</p>
            <p>{{ notification.fields.all }}</p>
            EOT;

        return $record;
    }

    public static function createFromTemplate(string $filePath, bool $failOnError = true): self
    {
        $record = self::fromParsedTemplate(NotificationTemplate::fromFile($filePath, $failOnError));
        $record->filepath = pathinfo($filePath, \PATHINFO_BASENAME);

        return $record;
    }

    public static function fromTemplateContent(string $content): self
    {
        return self::fromParsedTemplate(NotificationTemplate::fromContent($content, ''));
    }

    public function rules(): array
    {
        return [
            [['name', 'handle', 'subject', 'fromName', 'fromEmail'], 'required'],
            [
                ['handle'],
                'unique',
                'targetAttribute' => ['handle', 'formId'],
                'message' => 'The handle "{value}" has already been taken.',
            ],
            [
                'bodyHtml',
                'required',
                'when' => static function ($model) {
                    return empty($model->bodyText);
                },
                'message' => 'Either HTML or Text body must be present',
            ],
            [
                'bodyText',
                'required',
                'when' => static function ($model) {
                    return empty($model->bodyHtml);
                },
                'message' => 'Either HTML or Text body must be present',
            ],
        ];
    }

    public function safeAttributes(): array
    {
        return [
            'name',
            'handle',
            'description',
            'wrapperId',
            'fromName',
            'fromEmail',
            'replyToName',
            'replyToEmail',
            'cc',
            'bcc',
            'subject',
            'autoText',
            'bodyHtml',
            'bodyText',
            'includeAttachments',
            'presetAssets',
            'pdfTemplateIds',
        ];
    }

    public function getWrapperId(): ?int
    {
        $wrapperId = $this->getAttribute('wrapperId');

        return null !== $wrapperId ? (int) $wrapperId : null;
    }

    public function getHandle(): string
    {
        return (string) ($this->getAttribute('handle') ?? '');
    }

    public function isFileBasedTemplate(): bool
    {
        return null !== $this->filepath && '' !== $this->filepath;
    }

    public function getFromName(): string
    {
        return (string) ($this->getAttribute('fromName') ?? '');
    }

    public function getFromEmail(): string
    {
        return (string) ($this->getAttribute('fromEmail') ?? '');
    }

    public function getCc()
    {
        return $this->getAttribute('cc');
    }

    public function getBcc()
    {
        return $this->getAttribute('bcc');
    }

    public function getReplyToName(): ?string
    {
        return $this->getAttribute('replyToName');
    }

    public function getReplyToEmail(): ?string
    {
        return $this->getAttribute('replyToEmail');
    }

    public function isIncludeAttachmentsEnabled(): bool
    {
        return (bool) $this->getAttribute('includeAttachments');
    }

    public function getSubject(): string
    {
        return (string) ($this->getAttribute('subject') ?? '');
    }

    public function getBodyHtml(): string
    {
        return (string) ($this->getAttribute('bodyHtml') ?? '');
    }

    public function getBodyText(): string
    {
        if ($this->isAutoText()) {
            return strip_tags($this->getBodyHtml());
        }

        return (string) ($this->getAttribute('bodyText') ?? '');
    }

    public function isAutoText(): bool
    {
        return (bool) $this->getAttribute('autoText');
    }

    public function getPresetAssets(): array|string|null
    {
        $presetAssets = $this->getAttribute('presetAssets');
        if (\is_array($presetAssets)) {
            return $presetAssets;
        }
        if ($presetAssets) {
            if (TwigHelper::isTwigValue($presetAssets)) {
                return $presetAssets;
            }

            return json_decode($presetAssets, true);
        }

        return null;
    }

    public function getPdfTemplateIdList(): array
    {
        $pdfTemplateIds = $this->getAttribute('pdfTemplateIds');
        if (\is_array($pdfTemplateIds)) {
            return $pdfTemplateIds;
        }

        if (\is_string($pdfTemplateIds)) {
            return json_decode($pdfTemplateIds, true) ?: [];
        }

        return [];
    }

    private static function fromParsedTemplate(NotificationTemplate $template): self
    {
        if (\is_string($template->isIncludeAttachments())) {
            $includeAttachments = 'true' === strtolower($template->isIncludeAttachments()) || '1' === $template->isIncludeAttachments();
        } else {
            $includeAttachments = $template->isIncludeAttachments();
        }

        $wrapperId = $template->getWrapperId();
        if (\is_string($wrapperId)) {
            $wrapperRecord = Freeform::getInstance()->notificationWrappers->getById((int) $wrapperId);
            if ($wrapperRecord) {
                $wrapperId = $wrapperRecord->id;
            } else {
                $wrapperId = null;
            }
        }

        $record = new self();
        $record->wrapperId = $wrapperId;
        $record->pdfTemplateIds = $template->getPdfTemplateIds();
        $record->name = $template->getName();
        $record->handle = $template->getHandle();
        $record->description = $template->getDescription();
        $record->fromEmail = $template->getFromEmail();
        $record->fromName = $template->getFromName();
        $record->cc = $template->getCc();
        $record->bcc = $template->getBcc();
        $record->subject = $template->getSubject();
        $record->replyToName = $template->getReplyToName();
        $record->replyToEmail = $template->getReplyToEmail();
        $record->bodyHtml = $template->getBody();
        $record->bodyText = $template->getTextBody();
        $record->includeAttachments = (bool) $includeAttachments;
        $record->presetAssets = $template->getPresetAssets();
        $record->autoText = $template->isAutoText();

        return $record;
    }
}
