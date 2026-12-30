<?php

namespace Solspace\Freeform\controllers;

use Solspace\Freeform\Bundles\Notifications\Providers\NotificationsPostedContentProvider;
use Solspace\Freeform\Library\Templates\TwigDiagnostics;
use yii\web\BadRequestHttpException;
use yii\web\Response;

class TwigDiagnosticsController extends BaseController
{
    public function actionInspect(): Response
    {
        $this->requireCpRequest();
        $this->requireLogin();
        $this->requirePostRequest();
        $this->requireAcceptsJson();

        $source = $this->request->getBodyParam('source');
        $context = $this->request->getBodyParam('context');
        if (!\is_string($source) || \strlen($source) > 65536) {
            throw new BadRequestHttpException();
        }

        $notificationContext = match ($context) {
            'notification:subject', 'notification:body', 'notification:replyToName', 'notification:cc', 'notification:bcc' => TwigDiagnostics::NOTIFICATION,
            'notification:fromName' => 'fromName',
            'notification:fromEmail' => 'fromEmail',
            'notification:replyToEmail' => 'replyToEmail',
            default => null,
        };
        if (null !== $notificationContext) {
            $field = substr($context, \strlen('notification:'));
            $source = \Craft::$container->get(NotificationsPostedContentProvider::class)->convertField($field, $source);
            $context = $notificationContext;
        } elseif (!\in_array($context, TwigDiagnostics::CONTEXTS, true)) {
            throw new BadRequestHttpException();
        }

        return $this->asJson(['warnings' => TwigDiagnostics::inspect($source, $context)]);
    }
}
