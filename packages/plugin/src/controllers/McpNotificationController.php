<?php

namespace Solspace\Freeform\controllers;

use craft\helpers\UrlHelper;
use Mcp\Exception\ToolCallException;
use Solspace\Freeform\Bundles\Mcp\NotificationDelivery;
use Solspace\Freeform\Freeform;
use yii\web\Response;

class McpNotificationController extends BaseController
{
    public function actionReview(): Response
    {
        $this->requireCpRequest();
        $this->requireLogin();
        $headers = \Craft::$app->getResponse()->getHeaders();
        $headers->set('Cache-Control', 'no-store, private');
        $headers->set('Referrer-Policy', 'no-referrer');
        $confirm = $this->request->getIsPost();
        $token = $confirm ? $this->request->getRequiredBodyParam('review') : $this->request->getRequiredQueryParam('review');

        try {
            if (!\is_string($token) || ($confirm && '1' !== $this->request->getBodyParam('confirmDelivery'))) {
                throw new ToolCallException('Confirm the delivery change before proceeding.');
            }
            $impact = NotificationDelivery::review($token, $confirm);
        } catch (ToolCallException $exception) {
            return $this->renderTemplate('freeform/forms/mcp-notification', ['error' => $exception->getMessage()]);
        }
        if ($confirm) {
            \Craft::$app->getSession()->setNotice(Freeform::t('Notification delivery updated.'));

            return $this->redirect(UrlHelper::cpUrl('freeform/forms/'.$impact['formId']));
        }

        return $this->renderTemplate('freeform/forms/mcp-notification', compact('impact', 'token'));
    }
}
