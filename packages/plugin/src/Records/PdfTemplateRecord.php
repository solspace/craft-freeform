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
