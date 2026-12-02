<?php

namespace Solspace\Freeform\Bundles\Form\Types\Surveys\EventListeners;

use CraftCms\Cms\Support\Url;
use Solspace\Freeform\Bundles\Form\Types\Surveys\Survey;
use Solspace\Freeform\Events\Forms\GenerateLinksEvent;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class AttachFormLinks extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(GenerateLinksEvent::class, static function (GenerateLinksEvent $event) {
                $form = $event->getForm();
                if (!$form instanceof Survey) {
                    return;
                }

                $label = Freeform::t('Survey Results');

                $event->add(
                    $label,
                    'survey',
                    Url::cpUrl('freeform/surveys/'.$form->getHandle()),
                    'linkList',
                    true,
                );
            })
        ;
    }

    public static function getPriority(): int
    {
        return 1500;
    }

    public static function isProOnly(): bool
    {
        return true;
    }
}
