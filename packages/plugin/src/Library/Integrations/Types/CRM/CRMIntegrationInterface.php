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

namespace Solspace\Freeform\Library\Integrations\Types\CRM;

use GuzzleHttp\Client;
use Solspace\Freeform\Events\Integrations\PushEvent;
use Solspace\Freeform\Library\Integrations\APIIntegrationInterface;
use Solspace\Freeform\Library\Integrations\DataObjects\FieldObject;
use Solspace\Freeform\Library\Integrations\PushableInterface;

interface CRMIntegrationInterface extends APIIntegrationInterface, PushableInterface
{
    /**
     * @deprecated 6.0.0 Listen for {@see PushEvent} via FreeformDispatcher
     */
    public const EVENT_ON_PUSH = 'on-push';

    /**
     * @return FieldObject[]
     */
    public function fetchFields(string $category, Client $client): array;
}
