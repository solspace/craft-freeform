<?php

namespace Solspace\Freeform\Tests\Http\Controllers\Embed;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Http\Controllers\Embed\EmbedController;

#[CoversClass(EmbedController::class)]
class EmbedControllerTest extends TestCase
{
    public function testFrameHeadersKeepTheLegacyFramePolicy(): void
    {
        $headers = EmbedController::frameHeaders();

        $this->assertSame('no-store, private', $headers['Cache-Control']);
        $this->assertSame('SAMEORIGIN', $headers['X-Frame-Options']);
        $this->assertSame("frame-ancestors 'self'", $headers['Content-Security-Policy']);
    }

    public function testRendersTheSharedEmbedTemplate(): void
    {
        $this->assertSame('freeform-embed/form', EmbedController::TEMPLATE);
        $this->assertFileExists(__DIR__.'/../../../../Bundles/Routing/Templates/form.twig');
    }
}
