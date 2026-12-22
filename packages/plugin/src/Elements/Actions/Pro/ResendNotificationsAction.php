<?php

namespace Solspace\Freeform\Elements\Actions\Pro;

use craft\base\ElementAction;
use craft\elements\db\ElementQueryInterface;
use craft\web\View;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\Forms\SendNotificationsEvent;
use Solspace\Freeform\Form\Form;
use Solspace\Freeform\Freeform;
use yii\base\Event;

class ResendNotificationsAction extends ElementAction
{
    public function getTriggerLabel(): string
    {
        return Freeform::t('Quick Resend');
    }

    public function performAction(ElementQueryInterface $query): bool
    {
        $templateMode = \Craft::$app->view->getTemplateMode();
        \Craft::$app->view->setTemplateMode(View::TEMPLATE_MODE_SITE);

        try {
            $freeform = Freeform::getInstance();
            $activity = $freeform->get('activity');

            /** @var Submission $submission */
            foreach ($query->skipContent(false)->all() as $submission) {
                $siteId = $submission->siteId ?: $query->siteId ?: \Craft::$app->getSites()->getCurrentSite()->id;
                $activity->record('email-resend-requested', $submission->formId, $submission->id, ['siteId' => $siteId]);

                $form = $submission->getForm();
                if (!$form) {
                    continue;
                }

                $form->valuesFromSubmission($submission);
                $event = new SendNotificationsEvent($form, $submission, $freeform->mailer, $siteId);
                Event::trigger(Form::class, Form::EVENT_SEND_NOTIFICATIONS, $event);
            }

            $this->setMessage('Notifications sent successfully.');
        } finally {
            \Craft::$app->view->setTemplateMode($templateMode);
        }

        return true;
    }
}
