<?php

return [
    'freeform/submissions' => 'freeform/submissions/index',
    'freeform/submissions/export' => 'freeform/submissions/export',
    'freeform/submissions/<id:\d+>' => 'freeform/submissions/edit',
    'freeform/submissions/<id:\d+>/uploads/<fieldId:\d+>/<assetId:\d+>' => 'freeform/submissions/download-upload',
    'freeform/submissions/save' => 'freeform/submissions/save',
    'freeform/submissions/delete' => 'freeform/submissions/delete',
    'freeform/submissions/<formHandle:[a-zA-Z0-9\-_]+>' => 'freeform/submissions/index',
];
