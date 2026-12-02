<?php

/**
 * Skipped entirely by RoutingBundle when NativeCpRoutes::isEnabled() (NATIVE_CP_COVERED_FILES).
 * Yii StatusesController deleted; FREEFORM_NATIVE_CP=0 needs git restore of that class.
 */
return [
    'freeform/settings/statuses' => 'freeform/statuses/index',
    'freeform/settings/statuses/new' => 'freeform/statuses/create',
    'freeform/settings/statuses/<id:\d+>' => 'freeform/statuses/edit',
    'freeform/settings/statuses/save' => 'freeform/statuses/save',
    'freeform/settings/statuses/delete' => 'freeform/statuses/delete',
];
