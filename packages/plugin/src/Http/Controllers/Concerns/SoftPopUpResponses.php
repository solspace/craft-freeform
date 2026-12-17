<?php

namespace Solspace\Freeform\Http\Controllers\Concerns;

use CraftCms\Cms\Support\Facades\Template;
use CraftCms\Cms\View\TemplateMode;
use Illuminate\Http\Response;
use Solspace\Freeform\Freeform;

/**
 * Craft 6 OAuth popup HTML responses (close script or error template).
 *
 * Replaces the deleted Yii `controllers\PopUpTrait` (no Yii {@see \yii\web\Response}).
 */
trait SoftPopUpResponses
{
    protected function closePopUpWindowResponse(): Response
    {
        return response(
            <<<'HTML'
                    <script>
                      window.opener && window.opener.postMessage({ type: 'oauth2', status: 'success' }, window.location.origin);
                      window.close();
                    </script>
                HTML,
            200,
            ['Content-Type' => 'text/html; charset=UTF-8'],
        );
    }

    protected function renderPopUpError(array|string $messages): Response
    {
        if (!\is_array($messages)) {
            $messages = [$messages];
        }

        Freeform::getInstance()->logger->getLogger('oauth', 'integrations')->error(
            'Integration authorization failed',
            ['controller' => static::class]
        );

        TemplateMode::set(TemplateMode::Cp);

        return response(
            Template::renderTemplate(
                'freeform/integrations/callback-error',
                ['messages' => $messages],
                TemplateMode::Cp,
            ),
            200,
            ['Content-Type' => 'text/html; charset=UTF-8'],
        );
    }
}
