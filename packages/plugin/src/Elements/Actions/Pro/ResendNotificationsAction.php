<?php

namespace Solspace\Freeform\Elements\Actions\Pro;

use CraftCms\Cms\Element\Actions\ElementAction;
use CraftCms\Cms\Element\Queries\Contracts\ElementQueryInterface;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\View\TemplateMode;
use Solspace\Freeform\Elements\Submission;
use Solspace\Freeform\Events\Forms\SendNotificationsEvent;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Library\Events\FreeformDispatcher;

class ResendNotificationsAction extends ElementAction
{
    public function getTriggerLabel(): string
    {
        return Freeform::t('Quick Resend');
    }

    public function performAction(ElementQueryInterface $query): bool
    {
        TemplateMode::with(TemplateMode::Site, static function () use ($query): void {
            $plugin = Freeform::getInstance();
            $mailer = $plugin->mailer;
            $dispatcher = app(FreeformDispatcher::class);

            /** @var Submission $submission */
            foreach ($query->skipContent(false)->all() as $submission) {
                $siteId = $submission->siteId ?: $query->siteId ?: Sites::getCurrentSite()->id;
                $plugin->get('activity')->record('email-resend-requested', $submission->formId, $submission->id, ['siteId' => $siteId]);
                $form = $submission->getForm();
                if (!$form) {
                    continue;
                }
                $form->valuesFromSubmission($submission);

                $dispatcher->dispatch(
                    new SendNotificationsEvent($form, $submission, $mailer, $siteId)
                );
            }
        });

        $this->setMessage('Notifications sent successfully.');

        return true;
    }
}
