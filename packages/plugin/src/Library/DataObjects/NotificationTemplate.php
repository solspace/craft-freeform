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

namespace Solspace\Freeform\Library\DataObjects;

use Solspace\Freeform\Library\Exceptions\DataObjects\EmailTemplateException;
use Solspace\Freeform\Library\Helpers\StringHelper;
use Solspace\Freeform\Library\Helpers\TwigHelper;
use Solspace\Freeform\Library\Serialization\Normalizers\IdentificatorInterface;
use Solspace\Freeform\Library\Templates\FormTemplateTwig;
use Solspace\Freeform\Records\NotificationTemplateRecord;
use Solspace\Freeform\Records\PdfTemplateRecord;
use Symfony\Component\Serializer\Annotation\Ignore;

class NotificationTemplate implements IdentificatorInterface
{
    public const METADATA_PATTERN = '/{#\s*__KEY__:\s*(.*)#}/';

    public int|string $id;
    public ?int $formId = null;
    public int|string|null $wrapperId = null;
    public array $pdfTemplateIds = [];
    public string $uid;

    public string $name;
    public string $handle;
    public ?string $description = null;
    public ?string $templateData = null;

    public string $fromEmail;
    public string $fromName;
    public ?string $replyToName = null;
    public ?string $replyToEmail = null;
    public ?string $cc = null;
    public ?string $bcc = null;

    public bool $includeAttachments;
    public array|string $presetAssets = [];

    public string $subject;
    public string $body;
    public string $textBody;
    public bool $autoText = false;

    public function __set(string $name, $value): void
    {
        if (property_exists($this, $name)) {
            $this->{$name} = $value;
        }
    }

    public static function fromRecord(NotificationTemplateRecord $record): self
    {
        $template = new self();

        $template->id = $record->id ?? $record->filepath;
        $template->uid = $record->uid ?? $record->filepath;
        $template->formId = $record->formId ?? null;
        $template->wrapperId = $record->wrapperId ?? null;
        $template->pdfTemplateIds = $record->getPdfTemplateIdList();
        $template->handle = $record->handle;
        $template->name = $record->name;
        $template->description = $record->description;
        $template->fromEmail = $record->getFromEmail();
        $template->fromName = $record->getFromName();
        $template->cc = $record->getCc();
        $template->bcc = $record->getBcc();
        $template->replyToName = $record->getReplyToName();
        $template->replyToEmail = $record->getReplyToEmail();
        $template->subject = $record->getSubject();
        $template->body = $record->getBodyHtml();
        $template->textBody = $record->getBodyText();
        $template->autoText = $record->autoText;
        $template->includeAttachments = (bool) $record->includeAttachments;
        $template->presetAssets = $record->getPresetAssets() ?? [];
        $template->pdfTemplateIds = $record->getPdfTemplateIdList();

        return $template;
    }

    public static function fromFile(string $filePath, bool $failOnError = true): self
    {
        $template = new self();

        $template->templateData = file_get_contents($filePath);
        $template->handle = pathinfo($filePath, \PATHINFO_FILENAME);
        $template->id = $template->handle;
        $template->uid = $template->handle;

        $name = $template->getMetadata('templateName');
        if (!$name) {
            $name = StringHelper::camelize(StringHelper::humanize(pathinfo($filePath, \PATHINFO_FILENAME)));
        }

        $template->name = $name;

        $template->description = $template->getMetadata('description');
        $template->fromEmail = $template->getMetadata('fromEmail', $failOnError) ?? '';
        $template->fromName = $template->getMetadata('fromName', $failOnError) ?? '';
        $template->cc = $template->getMetadata('cc');
        $template->bcc = $template->getMetadata('bcc');
        $template->replyToName = $template->getMetadata('replyToName');
        $template->replyToEmail = $template->getMetadata('replyToEmail');
        $template->subject = $template->getMetadata('subject', $failOnError) ?? '';

        ['bodyHtml' => $template->body, 'bodyText' => $template->textBody, 'autoText' => $template->autoText] = self::getFileBodies($template->templateData);

        $includeAttachments = $template->getMetadata('includeAttachments');
        $template->includeAttachments = $includeAttachments && 'true' === strtolower($includeAttachments);

        $template->wrapperId = $template->getMetadata('wrapperId') ?? '';

        $presetAssets = $template->getMetadata('presetAssets');
        if ($presetAssets) {
            $isTwigValue = TwigHelper::isTwigValue($presetAssets);
            if ($isTwigValue) {
                $template->presetAssets = $presetAssets;
            } else {
                $template->presetAssets = StringHelper::extractSeparatedValues($presetAssets);
            }
        }

        $pdfTemplateIds = $template->getMetadata('pdfTemplates');
        if ($pdfTemplateIds) {
            $isTwigValue = TwigHelper::isTwigValue($pdfTemplateIds);
            $idArrayString = $pdfTemplateIds;
            if ($isTwigValue) {
                $idArrayString = FormTemplateTwig::render($pdfTemplateIds, []);
            }

            $idArrayString = trim($idArrayString);
            if ('' !== $idArrayString) {
                $template->pdfTemplateIds = StringHelper::extractSeparatedValues($idArrayString);
            }
        }

        return $template;
    }

    /** Extract the file's message bodies without evaluating notification metadata. */
    public static function getFileBodies(string $source): array
    {
        $textPattern = "/({#\\s*text\\s*#}\n?)([\\s\\S]*)({#\\s*\\/text\\s*#}\n?)/";
        $hasText = preg_match($textPattern, $source, $textMatches);

        return [
            'bodyHtml' => preg_replace("/{#.*#}\n?/", '', $hasText ? preg_replace($textPattern, '', $source) : $source),
            'bodyText' => preg_replace("/{#.*#}\n?/", '', $hasText ? $textMatches[2] : $source),
            'autoText' => !$hasText,
        ];
    }

    #[Ignore]
    public function isFile(): bool
    {
        return !is_numeric($this->id);
    }

    #[Ignore]
    public function isDb(): bool
    {
        return !$this->isFile();
    }

    public function getId(): int|string
    {
        return $this->id;
    }

    public function getUid(): string
    {
        return $this->uid;
    }

    public function getFormId(): ?int
    {
        return $this->formId;
    }

    public function getWrapperId(): int|string|null
    {
        return $this->wrapperId;
    }

    public function getPdfTemplateIds(): array
    {
        return $this->pdfTemplateIds;
    }

    /**
     * @return PdfTemplateRecord[]
     */
    public function getPdfTemplateRecords(): array
    {
        if (!$this->pdfTemplateIds) {
            return [];
        }

        return PdfTemplateRecord::findAll(['id' => $this->pdfTemplateIds]);
    }

    public function getNormalizeIdentificator(): int|string|null
    {
        return $this->getId();
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getHandle(): string
    {
        return $this->handle;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getTemplateData(): ?string
    {
        return $this->templateData;
    }

    public function getFromEmail(): string
    {
        return $this->fromEmail;
    }

    public function getFromName(): string
    {
        return $this->fromName;
    }

    public function getCc(): ?string
    {
        return $this->cc;
    }

    public function getBcc(): ?string
    {
        return $this->bcc;
    }

    public function getReplyToName(): ?string
    {
        return $this->replyToName;
    }

    public function getReplyToEmail(): ?string
    {
        return $this->replyToEmail;
    }

    public function isIncludeAttachments(): bool
    {
        return $this->includeAttachments;
    }

    public function getPresetAssets(): array|string|null
    {
        return $this->presetAssets;
    }

    public function getSubject(): string
    {
        return $this->subject;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function getTextBody(): string
    {
        return $this->textBody;
    }

    public function isAutoText(): bool
    {
        return $this->autoText;
    }

    private function getMetadata(string $key, bool $required = false): ?string
    {
        $value = null;
        $pattern = str_replace('__KEY__', $key, self::METADATA_PATTERN);

        if (preg_match($pattern, $this->templateData, $matches)) {
            [$_, $value] = $matches;
            $value = trim($value);
        } elseif ($required) {
            throw new EmailTemplateException(\sprintf("Email template does not contain '%s'", $key));
        }

        return $value;
    }
}
