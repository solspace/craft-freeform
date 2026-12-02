<?php

namespace Solspace\Freeform\Integrations\Other\Supabase;

use Psr\Http\Message\RequestInterface;
use Solspace\Freeform\Events\Integrations\CrmIntegrations\ProcessValueEvent;
use Solspace\Freeform\Events\Integrations\GetAuthorizedClientEvent;
use Solspace\Freeform\Library\Bundles\FeatureBundle;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Library\Exceptions\Integrations\IntegrationException;

/**
 * Craft 6 controller for: `Http\Controllers\Integrations\SupabaseController` + `routes/cp.php`.
 * Yii SupabaseController deleted; UrlManager rules removed.
 */
class SupabaseBundle extends FeatureBundle
{
    public function __construct(?FreeformDispatcher $dispatcher = null)
    {
        $dispatcher ??= app(FreeformDispatcher::class);
        $dispatcher->listen(GetAuthorizedClientEvent::class, [$this, 'configureClient']);
        $dispatcher->listen(ProcessValueEvent::class, [$this, 'processValue']);
    }

    public static function isProOnly(): bool
    {
        return true;
    }

    public function configureClient(GetAuthorizedClientEvent $event): void
    {
        $integration = $event->getIntegration();
        if (!$integration instanceof Supabase) {
            return;
        }
        $event->addConfig([
            'allow_redirects' => false,
            'timeout' => 30,
            'connect_timeout' => 10,
        ]);
        $event->pushToStack(static function (callable $handler) use ($integration) {
            return static function (RequestInterface $request, array $options) use ($handler, $integration) {
                $uri = $request->getUri();
                if ($uri->getScheme().'://'.$uri->getAuthority() !== $integration->getProjectUrl()
                    || !str_starts_with($uri->getPath(), '/rest/v1/')
                ) {
                    throw new IntegrationException('Refusing to send a Supabase API key outside the configured project Data API.');
                }
                $key = $integration->getApiKey();
                $request = $request->withHeader('apikey', $key)
                    ->withHeader('Accept-Profile', $integration->getSchema())
                    ->withHeader('Content-Profile', $integration->getSchema())
                ;
                // Current secret keys are not JWTs and must not be used as bearer tokens.
                if (!str_starts_with($key, 'sb_secret_')) {
                    $request = $request->withHeader('Authorization', 'Bearer '.$key);
                } else {
                    $request = $request->withoutHeader('Authorization');
                }

                return $handler($request, $options);
            };
        }, 'supabase-auth');
    }

    public function processValue(ProcessValueEvent $event): void
    {
        if (!$event->getIntegration() instanceof Supabase) {
            return;
        }

        $event->setValue(SupabaseValueConverter::convert($event->getIntegrationField(), $event->getValue(), $event->getFreeformField()));
        // Preserve structured data, signed numbers, zero and false before the shared processor runs.
        $event->handled = true;
    }
}
