<?php

namespace Solspace\Freeform\Integrations\Single\PostForwarding;

use GuzzleHttp\Handler\CurlHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\RequestOptions;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\UriInterface;
use Solspace\Freeform\Library\Security\RemoteUrlValidator;

final class PostForwardingDestination
{
    private const FIXED_ORIGIN_REQUIRED = 'Use a fixed HTTP or HTTPS host. Keep Twig in the path or query string.';

    public function __construct(private RemoteUrlValidator $validator = new RemoteUrlValidator()) {}

    public function getConfigurationError(mixed $source): ?string
    {
        if (null === $source || '' === $source) {
            return null;
        }
        if (!\is_string($source)) {
            return self::FIXED_ORIGIN_REQUIRED;
        }
        // Whole-URL references are resolved and checked when forwarding runs.
        if (preg_match('/\A(?:\$\w+|\$\{\w+\}|@\w+)(?:\z|\/)/', $source)) {
            return null;
        }

        try {
            $host = trim($this->getFixedOrigin($source)->getHost(), '[]');
        } catch (\InvalidArgumentException) {
            return self::FIXED_ORIGIN_REQUIRED;
        }
        if ('' === $host) {
            return self::FIXED_ORIGIN_REQUIRED;
        }
        if (false !== filter_var($host, \FILTER_VALIDATE_IP) && !$this->validator->isPublicIpAddress($host)) {
            return 'Use a public IP address in the Post Forwarding URL.';
        }

        return null;
    }

    public function getFixedOrigin(string $template): UriInterface
    {
        if (!preg_match('~\Ahttps?://[a-z0-9.\-\[\]:]+(?=[/?#]|\z)~i', $template, $matches)) {
            throw new \InvalidArgumentException('Use a fixed HTTP or HTTPS host in the Post Forwarding URL. Twig variables can be used in the path or query string.');
        }

        return new Uri($matches[0]);
    }

    public function requireSameOrigin(UriInterface $origin, UriInterface $destination): void
    {
        if ($origin->getScheme() !== $destination->getScheme() || $origin->getAuthority() !== $destination->getAuthority()) {
            throw new \InvalidArgumentException('The Post Forwarding URL changed its configured origin.');
        }
    }

    public function getRequestOptions(UriInterface $origin, RequestInterface $request): array
    {
        $this->requireSameOrigin($origin, $request->getUri());
        if (0 !== strcasecmp($request->getHeaderLine('Host'), $origin->getAuthority())) {
            throw new \InvalidArgumentException('The Post Forwarding request host must match its configured URL.');
        }

        try {
            $target = $this->validator->validate((string) $request->getUri());
        } catch (\InvalidArgumentException $exception) {
            throw new \InvalidArgumentException('The Post Forwarding URL must resolve to a public HTTP or HTTPS destination.', previous: $exception);
        }

        if (!\extension_loaded('curl') || !\defined('CURLOPT_RESOLVE')) {
            throw new \RuntimeException('Post Forwarding destination validation requires the PHP cURL extension.');
        }

        return [
            RequestOptions::ALLOW_REDIRECTS => false,
            RequestOptions::CONNECT_TIMEOUT => 10,
            RequestOptions::TIMEOUT => 30,
            RequestOptions::PROXY => '',
            'handler' => HandlerStack::create(new CurlHandler()),
            'curl' => [\CURLOPT_FOLLOWLOCATION => false] + RemoteUrlValidator::getPinnedCurlOptions($target),
        ];
    }
}
