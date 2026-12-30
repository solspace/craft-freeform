<?php

namespace Solspace\Freeform\Tests\Migrations;

use craft\services\ProjectConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\migrations\m261226_140000_RenameMcpConfirmationSetting;

#[CoversClass(m261226_140000_RenameMcpConfirmationSetting::class)]
class RenameMcpConfirmationSettingTest extends TestCase
{
    #[TestWith([true, false])]
    #[TestWith([false, true])]
    public function testRenamesTheStoredSettingAndPreservesTheApprovalPolicy(bool $required, bool $allowed): void
    {
        $config = $this->createMock(ProjectConfig::class);
        $config->method('get')->with('plugins.freeform.settings')->willReturn([
            'requireMcpDestructiveConfirmation' => $required,
            'allowMcpSubmissionValues' => true,
        ]);
        $config->expects(self::once())->method('set')->with('plugins.freeform.settings', [
            'allowMcpSubmissionValues' => true,
            'allowMcpDestructiveActionsWithoutConfirmation' => $allowed,
        ])->willReturn(true);

        $this->migrate($config);
    }

    #[TestWith([true, false])]
    #[TestWith([false, true])]
    public function testDefersToReadOnlyOrIncomingProjectConfig(bool $readOnly, bool $applying): void
    {
        $config = $this->createMock(ProjectConfig::class);
        $config->readOnly = $readOnly;
        $config->method('getIsApplyingExternalChanges')->willReturn($applying);
        $config->expects(self::never())->method('set');

        $this->migrate($config);
    }

    private function migrate(ProjectConfig $config): void
    {
        $previousApp = \Craft::$app;
        \Craft::$app = new class($config) {
            public function __construct(private ProjectConfig $config) {}

            public function getProjectConfig(): ProjectConfig
            {
                return $this->config;
            }
        };

        try {
            $migration = (new \ReflectionClass(m261226_140000_RenameMcpConfirmationSetting::class))->newInstanceWithoutConstructor();
            self::assertTrue($migration->safeUp());
        } finally {
            \Craft::$app = $previousApp;
        }
    }
}
