<?php

namespace Solspace\Freeform\Tests\Integrations\Single;

use GuzzleHttp\Psr7\Request;
use GuzzleHttp\RequestOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Integrations\Single\PostForwarding\PostForwardingDestination;
use Solspace\Freeform\Integrations\Single\PostForwarding\PostForwardingUrlPolicy;
use Solspace\Freeform\Library\Helpers\IsolatedTwig;
use Solspace\Freeform\Library\Security\RemoteUrlValidator;

#[CoversClass(PostForwardingDestination::class)]
class PostForwardingDestinationTest extends TestCase
{
    public function testPathAndQueryVariablesWorkWithAFixedDestination(): void
    {
        if (!\extension_loaded('curl')) {
            self::markTestSkipped('The PHP cURL extension is required.');
        }

        $destination = new PostForwardingDestination(new RemoteUrlValidator(static fn () => ['8.8.8.8']));
        $template = 'https://receiver.example/{{ form.handle }}?record={{ submission.id }}';
        $url = (new IsolatedTwig())->render($template, ['form' => ['handle' => 'contact'], 'submission' => ['id' => 7]]);
        $options = $destination->getRequestOptions($destination->getFixedOrigin($template), new Request('POST', $url));

        self::assertSame('https://receiver.example/contact?record=7', $url);
        self::assertFalse($options[RequestOptions::ALLOW_REDIRECTS]);
        self::assertSame('', $options[RequestOptions::PROXY]);
        self::assertIsCallable($options['handler']);
        self::assertFalse($options['curl'][\CURLOPT_FOLLOWLOCATION]);
        self::assertSame(['receiver.example:443:8.8.8.8'], $options['curl'][\CURLOPT_RESOLVE]);
    }

    #[TestWith(['{{ submission.receiver }}'])]
    #[TestWith(['https://{{ submission.region }}.example/receive'])]
    #[TestWith(['https://receiver.example:{{ submission.port }}/receive'])]
    public function testTemplateMustDeclareAFixedOrigin(string $template): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new PostForwardingDestination())->getFixedOrigin($template);
    }

    public function testPrivateDestinationFailsValidation(): void
    {
        $destination = new PostForwardingDestination(new RemoteUrlValidator(static fn () => ['10.1.2.3']));
        $url = 'https://internal.example/receive';
        $this->expectException(\InvalidArgumentException::class);

        $destination->getRequestOptions($destination->getFixedOrigin($url), new Request('POST', $url));
    }

    public function testRequestMustStillMatchTheConfiguredOrigin(): void
    {
        $destination = new PostForwardingDestination();
        $origin = $destination->getFixedOrigin('https://receiver.example/receive');
        $this->expectException(\InvalidArgumentException::class);

        $destination->getRequestOptions($origin, new Request('POST', 'https://other.example/receive'));
    }

    public function testApprovalMatchesOnlyItsFormIntegrationAndSavedSource(): void
    {
        $url = 'https://receiver.example/receive';
        $approval = PostForwardingUrlPolicy::approvalHash(10, 7, $url);

        self::assertTrue(PostForwardingUrlPolicy::isApproved(10, 7, 7, $approval, $url));
        self::assertFalse(PostForwardingUrlPolicy::isApproved(11, 7, 7, $approval, $url));
        self::assertFalse(PostForwardingUrlPolicy::isApproved(10, 8, 7, $approval, $url));
        self::assertFalse(PostForwardingUrlPolicy::isApproved(10, 7, 7, $approval, $url.'/next'));
        self::assertFalse(PostForwardingUrlPolicy::isApproved(10, 7, 7, null, $url));
    }
}
