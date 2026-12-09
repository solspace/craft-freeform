<?php

namespace Solspace\Freeform\Integrations\Elements\User\EventListeners;

use CraftCms\Cms\Support\Facades\Assets;
use Solspace\Freeform\Events\Integrations\ElementIntegrations\ProcessValueEvent;
use Solspace\Freeform\Fields\Interfaces\FileUploadInterface;
use Solspace\Freeform\Integrations\Elements\User\User;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class PhotoTransform extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        ($dispatcher ?? app(FreeformDispatcher::class))
            ->listen(ProcessValueEvent::class, [$this, 'processPhoto'])
        ;
    }

    public function processPhoto(ProcessValueEvent $event): void
    {
        if (!$event->getIntegration() instanceof User) {
            return;
        }

        if ('photo' !== $event->getHandle()) {
            return;
        }

        $value = $event->getValue();
        $field = $event->getFreeformField();

        if (empty($value)) {
            $event->isValid = false;

            return;
        }

        if ($field instanceof FileUploadInterface) {
            $asset = $field->getAssets()->one();
            if ($asset) {
                $event->setValue($asset);
            }

            return;
        }

        $assetId = $value;
        if (\is_array($assetId)) {
            $assetId = reset($value);
        }

        if ($assetId && is_numeric($assetId)) {
            $asset = Assets::getAssetById((int) $assetId);
            if ($asset) {
                $event->setValue($asset);
            }
        }
    }
}
