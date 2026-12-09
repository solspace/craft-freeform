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

namespace Solspace\Freeform\Models;

use Solspace\Freeform\Library\Models\SoftModelBag;

/** Plain DTO + SoftModelBag. */
class IntegrationsQueueModel
{
    use SoftModelBag;

    /** @var int */
    public $id;

    /** @var int */
    public $submissionId;

    /** @var string */
    public $fieldHash;

    /** @var string */
    public $integrationType;

    /** @var string */
    public $status;

    /** @var string */
    public $fieldValuesJson;
}
