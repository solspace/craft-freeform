<?php

namespace Solspace\Freeform\Tests\Library\Configuration;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Configuration\FreeformConfig;

#[CoversClass(FreeformConfig::class)]
class FreeformConfigNativeApiTest extends TestCase
{
    public function testCollectsOnlyNativeRoutesAsAnchoredPatterns(): void
    {
        $routes = FreeformConfig::collectNativeRoutes([
            ['uri' => 'admin/freeform/api/native/forms', 'methods' => ['GET', 'HEAD']],
            ['uri' => 'admin/freeform/api/native/forms', 'methods' => ['POST']],
            ['uri' => 'admin/freeform/api/native/forms/{id}', 'methods' => ['GET', 'HEAD'], 'wheres' => ['id' => '[0-9]+']],
            ['uri' => '{cpTrigger}/freeform/api/native/limited-users/{id}', 'methods' => ['GET'], 'wheres' => ['id' => 'new|\d+']],
            ['uri' => 'freeform/api/native/queue/ping', 'methods' => ['GET', 'POST', 'HEAD']],
            ['uri' => 'admin/freeform/api/forms', 'methods' => ['GET']],
            ['uri' => 'admin/dashboard', 'methods' => ['GET']],
        ]);

        $this->assertSame([
            ['methods' => ['GET'], 'pattern' => '^forms$'],
            ['methods' => ['POST'], 'pattern' => '^forms$'],
            ['methods' => ['GET'], 'pattern' => '^forms\/(?:[0-9]+)$'],
            ['methods' => ['GET'], 'pattern' => '^limited\-users\/(?:new|\d+)$'],
            ['methods' => ['GET', 'POST'], 'pattern' => '^queue\/ping$'],
        ], $routes);
    }

    public function testPatternsMatchLikeTheRouter(): void
    {
        $routes = FreeformConfig::collectNativeRoutes([
            ['uri' => 'admin/freeform/api/native/forms/settings', 'methods' => ['GET']],
            ['uri' => 'admin/freeform/api/native/forms/{id}', 'methods' => ['GET'], 'wheres' => ['id' => '[0-9]+']],
            ['uri' => 'admin/freeform/api/native/integrations/properties/{type}/{integration}', 'methods' => ['GET']],
        ]);

        $matches = static function (string $path) use ($routes): bool {
            foreach ($routes as $route) {
                if (preg_match('#'.$route['pattern'].'#', $path)) {
                    return true;
                }
            }

            return false;
        };

        $this->assertTrue($matches('forms/settings'));
        $this->assertTrue($matches('forms/12'));
        $this->assertFalse($matches('forms/abc'));
        $this->assertFalse($matches('forms/12/extra'));
        $this->assertTrue($matches('integrations/properties/crm/hubspot'));
        $this->assertFalse($matches('integrations/properties/crm'));
    }

    public function testSkipsRoutesWithNoRelevantMethods(): void
    {
        $this->assertSame([], FreeformConfig::collectNativeRoutes([
            ['uri' => 'freeform/api/native/embed/{handle}', 'methods' => ['OPTIONS']],
            ['uri' => 'freeform/api/native/', 'methods' => ['GET']],
        ]));
    }
}
