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

use Solspace\Freeform\Library\Persistence\Record;
use Solspace\Freeform\Library\Templates\FormTemplateTwig;
use Twig\Error\Error as TwigError;

/**
 * @property int    $id
 * @property string $name
 * @property string $description
 * @property string $fileName
 * @property string $body
 * @property int    $sortOrder
 */
class PdfTemplateRecord extends Record
{
    public const TABLE = '{{%freeform_pdf_templates}}';

    public static function tableName(): string
    {
        return self::TABLE;
    }

    /**
     * Hydrates a record from a raw row (e.g. Eloquent repository) like `find()` would.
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

    public function rules(): array
    {
        return [[['name', 'fileName'], 'required']];
    }

    public function getBody(): string
    {
        return (string) ($this->getAttribute('body') ?? '');
    }

    public function hasAdvancedTwigApproval(): bool
    {
        return null !== $this->getAttribute('advancedTwigFingerprint');
    }

    public function isAdvancedTwigApproved(): bool
    {
        $approval = $this->getAttribute('advancedTwigFingerprint');

        return \is_string($approval) && hash_equals($approval, self::twigSourceFingerprint((string) $this->fileName, $this->getBody()));
    }

    public function setAdvancedTwigApproval(bool $approved): void
    {
        $this->setAttribute('advancedTwigFingerprint', $approved ? self::twigSourceFingerprint((string) $this->fileName, $this->getBody()) : null);
    }

    public static function twigSourceFingerprint(string $fileName, string $body): string
    {
        return hash('sha256', \strlen($fileName).':'.$fileName.$body);
    }

    public function matchesTwigSource(string $fileName, string $body): bool
    {
        // Browser form submission can normalize line endings. Keep the original stored source.
        $normalize = static fn (string $source): string => str_replace(["\r\n", "\r"], "\n", $source);

        return $normalize((string) $this->fileName) === $normalize($fileName)
            && $normalize($this->getBody()) === $normalize($body);
    }

    public function validateRestrictedTwig(): bool
    {
        foreach (['fileName', 'body'] as $field) {
            try {
                FormTemplateTwig::validate((string) $this->getAttribute($field));
            } catch (TwigError $exception) {
                $this->addError($field, FormTemplateTwig::validationMessage($exception, 'body' === $field));
            }
        }

        return $this->errors()->isEmpty();
    }

    public function safeAttributes(): array
    {
        return [
            'name',
            'description',
            'fileName',
            'body',
        ];
    }
}
