<?php

namespace Solspace\Freeform\Library\Integrations;

use GuzzleHttp\Client;
use Solspace\Freeform\Events\Integrations\AfterProcessMappingEvent;
use Solspace\Freeform\Events\Integrations\AuthorizeIntegrationEvent;
use Solspace\Freeform\Events\Integrations\BeforeProcessMappingEvent;
use Solspace\Freeform\Events\Integrations\CrmIntegrations\ProcessValueEvent;

interface APIIntegrationInterface extends IntegrationInterface
{
    /**
     * @deprecated 6.0.0 Listen for {@see AuthorizeIntegrationEvent} via FreeformDispatcher
     */
    public const EVENT_TRIGGER_AUTHORIZE = 'trigger-authorize';

    /**
     * @deprecated 6.0.0 Listen for {@see ProcessValueEvent} via FreeformDispatcher
     */
    public const EVENT_PROCESS_VALUE = 'process-value';

    /**
     * @deprecated 6.0.0 Listen for {@see BeforeProcessMappingEvent} via FreeformDispatcher
     */
    public const EVENT_BEFORE_PROCESS_MAPPING = 'before-process-mapping';

    /**
     * @deprecated 6.0.0 Listen for {@see AfterProcessMappingEvent} via FreeformDispatcher
     */
    public const EVENT_AFTER_PROCESS_MAPPING = 'after-process-mapping';

    public function checkConnection(Client $client): bool;

    public function getApiRootUrl(): string;
}
