<?php

namespace Solspace\Freeform\Elements\Actions;

use CraftCms\Cms\Element\Actions\ElementAction;
use CraftCms\Cms\Element\Queries\Contracts\ElementQueryInterface;
use CraftCms\Cms\Support\Facades\HtmlStack;
use Solspace\Freeform\Freeform;

class SendNotificationAction extends ElementAction
{
    public function getTriggerLabel(): string
    {
        return Freeform::t('Send Notifications...');
    }

    public function getTriggerHtml(): ?string
    {
        $type = json_encode(static::class);

        $js = <<<EOT
            (function()
            {
            	var trigger = new Craft.ElementActionTrigger({
            		handle: 'Freeform_SendAdditionalNotification',
            		batch: true,
            		type: {$type},
            		activate: function(\$selectedItems)
            		{
            		    var ids = [];
            		    \$selectedItems.each(function() {
            		        ids.push($(this).data("id"));
            		    });

                        window.freeform_notify(ids);
            		}
            	});
            })();
            EOT;

        HtmlStack::js($js);

        return null;
    }

    public function performAction(ElementQueryInterface $query): bool
    {
        return true;
    }
}
