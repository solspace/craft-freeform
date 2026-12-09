<?php

use Solspace\Freeform\Http\Controllers\Api\NativeApiRoutes;

// CRM field options. Native twin: CrmIntegrationsController.
if (NativeApiRoutes::isEnabled()) {
    return [];
}

return [
    'freeform/api/integrations/crm/fields/<category:[a-zA-Z0-9_\-]+>' => 'freeform/api/integrations/crm/fields',
];
