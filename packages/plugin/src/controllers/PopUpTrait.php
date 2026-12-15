<?php

namespace Solspace\Freeform\controllers;

use craft\web\View;
use yii\web\Response;

trait PopUpTrait
{
    protected function closePopUpWindowResponse(): Response
    {
        $this->response->format = Response::FORMAT_HTML;
        $this->response->statusCode = 200;
        $this->response->content = <<<'HTML'
                <script>
                  if (window.opener) {
                      window.opener.postMessage({ type: 'oauth2', status: 'success' }, window.location.origin);
                  } else {
                      window.close();
                  }
                </script>
            HTML;

        return $this->response;
    }

    protected function renderPopUpError(array|string $messages): Response
    {
        if (!\is_array($messages)) {
            $messages = [$messages];
        }

        // Render the standalone document without registering the Control Panel page assets.
        $this->response->format = Response::FORMAT_HTML;
        $this->response->content = \Craft::$app->getView()->renderTemplate(
            'freeform/integrations/callback-error',
            ['messages' => $messages],
            View::TEMPLATE_MODE_CP,
        );

        return $this->response;
    }
}
