<?php

namespace Solspace\Freeform\Tests\Bundles\Mcp;

use CraftCms\Cms\Database\Table;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Mcp\SecurityPolicy;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversClass(SecurityPolicy::class)]
class SecurityPolicyTest extends TestCase
{
    use UsesCraft6Container;

    public function testFreshCallsUseTheCurrentAppliedSecuritySettings(): void
    {
        Schema::create(Table::PROJECTCONFIG, static function (Blueprint $table): void {
            $table->string('path')->primary();
            $table->text('value');
        });
        $config = DB::table(Table::PROJECTCONFIG);

        self::assertTrue(SecurityPolicy::requiresDestructiveConfirmation());
        self::assertFalse(SecurityPolicy::allowsSubmissionValues());

        $confirmation = 'plugins.freeform.settings.requireMcpDestructiveConfirmation';
        $values = 'plugins.freeform.settings.allowMcpSubmissionValues';
        $config->insert([
            ['path' => $confirmation, 'value' => 'false'],
            ['path' => $values, 'value' => 'true'],
        ]);
        self::assertFalse(SecurityPolicy::requiresDestructiveConfirmation());
        self::assertTrue(SecurityPolicy::allowsSubmissionValues());

        (clone $config)->where('path', $confirmation)->update(['value' => 'true']);
        (clone $config)->where('path', $values)->update(['value' => 'false']);
        self::assertTrue(SecurityPolicy::requiresDestructiveConfirmation());
        self::assertFalse(SecurityPolicy::allowsSubmissionValues());
    }
}
