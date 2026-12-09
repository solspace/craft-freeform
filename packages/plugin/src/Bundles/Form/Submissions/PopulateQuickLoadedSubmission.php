<?php

namespace Solspace\Freeform\Bundles\Form\Submissions;

use Solspace\Freeform\Events\Forms\QuickLoadEvent;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class PopulateQuickLoadedSubmission extends PopulateSubmission
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(QuickLoadEvent::class, [$this, 'populateSubmissionValues'])
        ;
    }

    public static function getPriority(): int
    {
        return 1500;
    }
}
