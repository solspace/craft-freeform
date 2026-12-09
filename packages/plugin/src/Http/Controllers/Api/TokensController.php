<?php

namespace Solspace\Freeform\Http\Controllers\Api;

use CraftCms\Cms\Cms;
use Illuminate\Http\JsonResponse;
use Solspace\Freeform\Events\Controllers\ConfigureCORSEvent;
use Solspace\Freeform\Http\Controllers\Concerns\RespondsWithSerializedJson;
use Solspace\Freeform\Library\Events\FreeformDispatcher;
use Solspace\Freeform\Services\Headless\HeadlessAccessService;

/**
 * Native Craft 6 front-end CSRF token endpoint.
 * Public path `freeform/tokens` when native API on; always at `freeform/api/native/tokens`.
 */
final class TokensController
{
    use RespondsWithSerializedJson;

    /**
     * @deprecated 6.0.0 Listen for {@see ConfigureCORSEvent} via FreeformDispatcher
     */
    public const EVENT_CONFIGURE_CORS = 'configure-tokens-cors';

    public function __construct(
        private readonly HeadlessAccessService $access,
        private readonly FreeformDispatcher $dispatcher,
    ) {}

    public function __invoke(): JsonResponse
    {
        $payload = new \stdClass();

        if (false === Cms::config()->enableCsrfProtection) {
            return $this->jsonPayload($payload)->withHeaders($this->corsHeaders());
        }

        $name = (string) config('session.csrf_token_name', '_token');
        $value = csrf_token();
        if ('' !== $name && null !== $value) {
            $payload->csrf = [
                'name' => $name,
                'value' => $value,
            ];
        }

        return $this->jsonPayload($payload)->withHeaders($this->corsHeaders());
    }

    /**
     * @return array<string, string>
     */
    private function corsHeaders(): array
    {
        if (!$this->access->isEnabled()) {
            return [];
        }

        $origins = $this->access->resolveSharedCorsOrigins();
        $headers = [
            'Access-Control-Allow-Methods' => 'GET, OPTIONS',
            'Access-Control-Allow-Headers' => 'Authorization, Cache-Control, Content-Type, X-CSRF-Token, X-Requested-With',
            'Access-Control-Allow-Credentials' => \in_array('*', $origins, true) ? 'false' : 'true',
            'Access-Control-Max-Age' => '600',
        ];

        $origin = request()->headers->get('Origin');
        if ($origin && (\in_array('*', $origins, true) || \in_array($origin, $origins, true))) {
            $headers['Access-Control-Allow-Origin'] = \in_array('*', $origins, true) ? '*' : $origin;
        } elseif (\in_array('*', $origins, true)) {
            $headers['Access-Control-Allow-Origin'] = '*';
        }

        $event = $this->dispatcher->dispatch(new ConfigureCORSEvent($headers));

        $out = [];
        foreach ($event->getHeaders() as $key => $value) {
            $out[(string) $key] = \is_array($value) ? implode(', ', $value) : (string) $value;
        }

        return $out;
    }
}
