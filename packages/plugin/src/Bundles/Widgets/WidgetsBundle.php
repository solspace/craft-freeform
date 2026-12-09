<?php

namespace Solspace\Freeform\Bundles\Widgets;

use CraftCms\Cms\Dashboard\Contracts\WidgetInterface;
use CraftCms\Cms\Dashboard\Widgets\Widget;
use CraftCms\Cms\Dashboard\WidgetTypes;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Helpers\ClassMapHelper;
use Solspace\Freeform\Library\Helpers\PermissionHelper;
use Solspace\Freeform\Library\Helpers\ResourceUrlHelper;
use Solspace\Freeform\Widgets\ExtraWidgetInterface;
use Solspace\Freeform\Widgets\FormDashboardOnlyWidgetInterface;

/**
 * Craft 6 widget type registration.
 *
 * Freeform widgets extend {@see Widget}:
 * body via `template()` → `craft:html-widget`; settings via `settingsUi`
 * (Choice/Text/Lightswitch — FormFields under the hood).
 */
class WidgetsBundle extends FeatureBundle
{
    public function __construct()
    {
        app(WidgetTypes::class)->defer(static function (WidgetTypes $widgetTypes) {
            if (!PermissionHelper::checkPermission('accessPlugin-freeform')) {
                return;
            }

            $freeformPath = ResourceUrlHelper::alias('@freeform');
            $classMap = ClassMapHelper::getMap($freeformPath.'/Widgets');

            $isPro = Freeform::getInstance()->isPro();
            $types = [];

            foreach ($classMap as $class => $path) {
                $reflectionClass = new \ReflectionClass($class);

                if (
                    !$reflectionClass->isSubclassOf(WidgetInterface::class)
                    || $reflectionClass->isAbstract()
                    || $reflectionClass->isInterface()
                    || $reflectionClass->implementsInterface(FormDashboardOnlyWidgetInterface::class)
                ) {
                    continue;
                }

                if (!$isPro && $reflectionClass->implementsInterface(ExtraWidgetInterface::class)) {
                    continue;
                }

                $types[] = $class;
            }

            if ($types) {
                $widgetTypes->register(...$types);
            }
        });
    }
}
