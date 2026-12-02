<?php

namespace Solspace\Freeform\Bundles\Form\Types\Surveys;

use CraftCms\Cms\View\TemplateMode;
use CraftCms\Cms\View\TemplateRoots;
use Solspace\Freeform\Events\Forms\Types\RegisterFormTypeEvent;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class SurveysBundle extends FeatureBundle
{
    public const PERMISSION_SURVEYS_ACCESS = 'freeform-surveys-access';
    public const PERMISSION_REPORTS_MANAGE = 'freeform-reports-manage';

    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(RegisterFormTypeEvent::class, static function (RegisterFormTypeEvent $event) {
                $event->addType(Survey::class);
            })
        ;

        app(TemplateRoots::class)->register(
            TemplateMode::Cp,
            'freeform-surveys',
            __DIR__.'/Templates',
        );
    }

    public static function isProOnly(): bool
    {
        return true;
    }
}
