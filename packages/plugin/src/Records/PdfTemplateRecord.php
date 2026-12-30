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

use craft\db\ActiveRecord;

/**
 * @property int    $id
 * @property string $name
 * @property string $description
 * @property string $fileName
 * @property string $body
 * @property int    $sortOrder
 */
class PdfTemplateRecord extends ActiveRecord
{
    public const TABLE = '{{%freeform_pdf_templates}}';

    public static function tableName(): string
    {
        return self::TABLE;
    }

    public function rules(): array
    {
        return [[['name', 'fileName'], 'required']];
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function hasAdvancedTwigApproval(): bool
    {
        return null !== $this->getAttribute('advancedTwigFingerprint');
    }

    public function isAdvancedTwigApproved(): bool
    {
        $approval = $this->getAttribute('advancedTwigFingerprint');

        return \is_string($approval) && hash_equals($approval, $this->getTwigSourceFingerprint());
    }

    public function setAdvancedTwigApproval(bool $approved): void
    {
        $this->setAttribute('advancedTwigFingerprint', $approved ? $this->getTwigSourceFingerprint() : null);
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

    private function getTwigSourceFingerprint(): string
    {
        $fileName = (string) $this->fileName;

        return hash('sha256', \strlen($fileName).':'.$fileName.$this->body);
    }
}
