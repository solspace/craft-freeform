<?php

use Solspace\Freeform\Http\Controllers\Api\NativeApiRoutes;

// Email-marketing lists/fields. Native twin: EmailMarketingIntegrationsController.
if (NativeApiRoutes::isEnabled()) {
    return [];
}

return [
    'freeform/api/integrations/email-marketing/lists' => 'freeform/api/integrations/email-marketing/lists',
    'freeform/api/integrations/email-marketing/fields/<category:[a-zA-Z0-9_\-]+>' => 'freeform/api/integrations/email-marketing/fields',
];
