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

namespace Solspace\Freeform\Models\Eloquent;

use CraftCms\Cms\Shared\BaseModel;
use CraftCms\Cms\Shared\Concerns\HasUid;
use Solspace\Freeform\Records\SpamReasonRecord;

/**
 * Eloquent equivalent of {@see SpamReasonRecord} for `freeform_spam_reason`.
 *
 * Craft 6 ONLY. Never reference without {@see SpamReasonRepository::isAvailable()}.
 *
 * @property int         $id
 * @property string      $uid
 * @property int         $submissionId
 * @property string      $reasonType
 * @property string      $reasonMessage
 * @property null|string $reasonValue
 * @property mixed       $dateCreated
 * @property mixed       $dateUpdated
 */
class SpamReasonModel extends BaseModel
{
    use HasUid;

    public const TABLE = 'freeform_spam_reason';

    protected $table = self::TABLE;

    protected $fillable = [
        'submissionId',
        'reasonType',
        'reasonMessage',
        'reasonValue',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'submissionId' => 'integer',
        ];
    }
}
