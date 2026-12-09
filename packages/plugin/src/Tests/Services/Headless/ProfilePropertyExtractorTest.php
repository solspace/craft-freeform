<?php

namespace Solspace\Freeform\Tests\Services\Headless;

use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Services\Headless\Profile\ProfilePropertyExtractor;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

#[CoversClass(ProfilePropertyExtractor::class)]
class ProfilePropertyExtractorTest extends TestCase
{
    use UsesCraft6Container;

    public function testExtractsAndCastsAllowListedProperties(): void
    {
        $this->stubRequest(
            query: ['properties' => ['eventId' => '42', 'slug' => 'spring-sale']],
            body: ['properties' => ['active' => 'true']],
        );

        $extractor = new ProfilePropertyExtractor();
        $result = $extractor->extract([
            'eventId' => ['type' => 'integer', 'required' => true],
            'slug' => ['type' => 'string'],
            'active' => ['type' => 'boolean'],
        ]);

        self::assertSame([
            'eventId' => 42,
            'slug' => 'spring-sale',
            'active' => true,
        ], $result);
    }

    public function testRejectsUnknownProperties(): void
    {
        $this->stubRequest(query: ['properties' => ['eventId' => '1', 'hack' => 'x']]);

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('Property "hack" is not allowed');

        (new ProfilePropertyExtractor())->extract([
            'eventId' => ['type' => 'integer'],
        ]);
    }

    public function testRequiresMissingRequiredProperty(): void
    {
        $this->stubRequest(query: []);

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('Missing required property "eventId"');

        (new ProfilePropertyExtractor())->extract([
            'eventId' => ['type' => 'integer', 'required' => true],
        ]);
    }

    public function testRejectsNonIntegerValues(): void
    {
        $this->stubRequest(query: ['properties' => ['eventId' => 'abc']]);

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('must be an integer');

        (new ProfilePropertyExtractor())->extract([
            'eventId' => ['type' => 'integer'],
        ]);
    }

    public function testRejectsUnsupportedTypes(): void
    {
        $this->stubRequest(query: ['properties' => ['meta' => '{}']]);

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('Unsupported property type');

        (new ProfilePropertyExtractor())->extract([
            'meta' => ['type' => 'json'],
        ]);
    }

    public function testExtractsPropertiesFromMultipartFreeformMetadata(): void
    {
        $this->stubRequest(
            query: [],
            body: ['_freeform' => json_encode(['properties' => ['eventId' => '7']])],
        );

        $result = (new ProfilePropertyExtractor())->extract([
            'eventId' => ['type' => 'integer', 'required' => true],
        ]);

        self::assertSame(['eventId' => 7], $result);
    }

    private function stubRequest(array $query = [], array $body = []): void
    {
        $request = Request::create('/', 'POST', $body, [], [], [
            'QUERY_STRING' => http_build_query($query),
        ]);
        // Re-apply query bag — Request::create QUERY_STRING parsing can flatten nested arrays oddly.
        $request->query->replace($query);
        $request->request->replace($body);
        app()->instance('request', $request);
    }
}
