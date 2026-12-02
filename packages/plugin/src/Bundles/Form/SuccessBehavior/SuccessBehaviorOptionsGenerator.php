<?php

namespace Solspace\Freeform\Bundles\Form\SuccessBehavior;

use Solspace\Freeform\Attributes\Property\Implementations\Options\OptionCollection;
use Solspace\Freeform\Attributes\Property\Implementations\Options\OptionsGeneratorInterface;
use Solspace\Freeform\Attributes\Property\Property;
use Solspace\Freeform\Form\Settings\Implementations\BehaviorSettings;
use Solspace\Freeform\Freeform;

class SuccessBehaviorOptionsGenerator implements OptionsGeneratorInterface
{
    public function fetchOptions(?Property $property): OptionCollection
    {
        $collection = new OptionCollection();

        $collection->add(
            BehaviorSettings::SUCCESS_BEHAVIOR_RELOAD,
            \CraftCms\Cms\t('Reload form with banner', [], 'freeform')
        );

        $this->addSuccessTemplateOption($collection);

        $collection->add(
            BehaviorSettings::SUCCESS_BEHAVIOR_REDIRECT_RETURN_URL,
            \CraftCms\Cms\t('Redirect to another URL', [], 'freeform')
        );

        $collection->add(
            BehaviorSettings::SUCCESS_BEHAVIOR_REDIRECT_ENTRY,
            \CraftCms\Cms\t('Redirect to an entry', [], 'freeform')
        );

        return $collection;
    }

    private function addSuccessTemplateOption(OptionCollection $optionCollection): void
    {
        $successTemplates = Freeform::getInstance()->settings->getSuccessTemplates();
        if (empty($successTemplates)) {
            return;
        }

        $optionCollection->add(
            BehaviorSettings::SUCCESS_BEHAVIOR_LOAD_SUCCESS_TEMPLATE,
            \CraftCms\Cms\t('Replace with success message', [], 'freeform')
        );
    }
}
