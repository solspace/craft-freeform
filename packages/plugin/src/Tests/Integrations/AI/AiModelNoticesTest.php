<?php

namespace Solspace\Freeform\Tests\Integrations\AI;

use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Integrations\AI\AiModelNotices;

/**
 * @coversNothing
 */
class AiModelNoticesTest extends TestCase
{
    public function testKnownAliasesFollowTheProviderDeadlineWithoutFlaggingOtherModels(): void
    {
        $before = AiModelNotices::registry(new \DateTimeImmutable('2026-12-10'));
        $onDate = AiModelNotices::registry(new \DateTimeImmutable('2026-12-11'));

        self::assertSame('retiring', $before['OpenAI']['gpt-5']['status']);
        self::assertSame('retired', $onDate['OpenAI']['gpt-5-2025-08-07']['status']);
        self::assertArrayNotHasKey('gpt-5.6-luna', $onDate['OpenAI']);
        self::assertSame('retired', $onDate['Anthropic']['claude-sonnet-4-5']['status']);
        self::assertNull(AiModelNotices::retirement('2026-13-05'));
    }

    public function testReplacementRequiresAnExistingRetirementNoticeAndAClearReplacement(): void
    {
        $today = new \DateTimeImmutable('2026-12-06');

        self::assertTrue(AiModelNotices::replacesRetiringModel('OpenAI', 'o3', 'gpt-6.2-sol', $today));
        self::assertTrue(AiModelNotices::replacesRetiringModel('Anthropic', 'claude-sonnet-4-5', 'claude-sonnet-5-5', $today));
        self::assertFalse(AiModelNotices::replacesRetiringModel('OpenAI', 'o3', 'o3', $today));
        self::assertFalse(AiModelNotices::replacesRetiringModel('OpenAI', 'o3', 'gpt-5', $today));
        self::assertFalse(AiModelNotices::replacesRetiringModel('OpenAI', 'gpt-6.2-sol', 'gpt-6-luna', $today));
        self::assertFalse(AiModelNotices::replacesRetiringModel('OpenAI', 'o3', ' ', $today));
    }

    public function testRejectionRequiresModelEvidenceAndPreservesTheResponseStream(): void
    {
        $requests = [
            [404, ['code' => 'model_not_found'], true],
            [404, ['status' => 'NOT_FOUND', 'message' => 'models/gemini-example is not found for API version v1beta.'], true],
            [404, ['status' => 'NOT_FOUND', 'message' => 'This endpoint was not found.'], false],
            [403, ['message' => 'The API key lacks required project privileges.'], false],
            [429, ['code' => 'model_not_found'], false],
        ];

        foreach ($requests as [$status, $error, $expected]) {
            $response = new Response($status, [], json_encode(['error' => $error]));
            $body = $response->getBody();
            $body->seek(2);
            $exception = new RequestException('Provider error', new Request('POST', 'https://example.test'), $response);

            self::assertSame($expected, AiModelNotices::isModelRejection($exception, 'gemini-example'));
            self::assertSame(2, $body->tell());
        }
    }
}
