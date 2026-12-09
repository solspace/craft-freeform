<?php

namespace Solspace\Freeform\Bundles\Notifications\SendListeners;

use JetBrains\PhpStorm\ArrayShape;
use Solspace\Freeform\Events\Notifications\PrepareNotificationEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\DataObjects\NotificationTemplate;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Notifications\Components\Recipients\RecipientCollection;
use Solspace\Freeform\Notifications\NotificationInterface;

class NotificationListener extends FeatureBundle
{
    #[ArrayShape([RecipientCollection::class, NotificationTemplate::class])]
    protected function getProcessedRecipientsAndTemplate(
        Form $form,
        NotificationInterface $notification,
        ?RecipientCollection $recipientCollection,
        ?NotificationTemplate $notificationTemplate
    ): array {
        $prepareEvent = app(FreeformDispatcher::class)->dispatch(
            new PrepareNotificationEvent($form, $notification, $recipientCollection, $notificationTemplate),
        );

        $notificationTemplate = $prepareEvent->getTemplate();
        $recipientCollection = $prepareEvent->getRecipients();

        return [$recipientCollection, $notificationTemplate];
    }
}
