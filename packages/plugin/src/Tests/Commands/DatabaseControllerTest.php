<?php

namespace Solspace\Freeform\Tests\Commands;

use Illuminate\Console\Command;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Console\Commands\DatabaseCheckIntegrityCommand;
use Solspace\Freeform\Console\Commands\DatabaseDeleteOrphansCommand;
use Solspace\Freeform\Console\Commands\DatabaseRepairForeignKeysCommand;
use Solspace\Freeform\Library\Database\DatabaseIntegrity;
use Solspace\Freeform\Library\Database\ForeignKeyRepair;
use Solspace\Freeform\Library\Database\IntegrityScan;
use Solspace\Freeform\Library\Database\OrphanCleanup;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

#[CoversClass(DatabaseRepairForeignKeysCommand::class)]
#[CoversClass(DatabaseDeleteOrphansCommand::class)]
#[CoversClass(DatabaseCheckIntegrityCommand::class)]
class DatabaseControllerTest extends TestCase
{
    public function testDefaultInvocationIsReadOnlyAndReportsIssues(): void
    {
        [$controller, $repair] = $this->fixture();
        $repair->expects($this->never())->method('restore');

        $this->assertSame(Command::FAILURE, $this->runCommand($controller));
    }

    public function testExplicitDryRunOverridesApply(): void
    {
        [$controller, $repair] = $this->fixture();
        $repair->expects($this->never())->method('restore');

        $this->assertSame(Command::FAILURE, $this->runCommand($controller, ['--apply' => true, '--dry-run' => true]));
    }

    public function testApplyRestoresUnblockedMissingKeys(): void
    {
        [$controller, $repair, $definition] = $this->fixture();
        $repair->expects($this->once())->method('restore')->with($definition);

        $this->assertSame(Command::SUCCESS, $this->runCommand($controller, ['--apply' => true]));
    }

    public function testApplyLeavesOrphanedRowsForReview(): void
    {
        [$controller, $repair] = $this->fixture('blocked', 9);
        $repair->expects($this->never())->method('restore');

        $this->assertSame(Command::FAILURE, $this->runCommand($controller, ['--apply' => true]));
    }

    public function testRepairFailureReturnsNonzeroExitCode(): void
    {
        [$controller, $repair] = $this->fixture();
        $repair->method('restore')->willThrowException(new \RuntimeException('DDL failed'));

        $this->assertSame(Command::FAILURE, $this->runCommand($controller, ['--apply' => true]));
    }

    public function testGeneralIntegrityCheckNeverRepairsEvenWithApply(): void
    {
        $controller = $this->getMockBuilder(DatabaseCheckIntegrityCommand::class)->onlyMethods(['createRepair', 'createIntegrity', 'createScan'])->getMock();
        $repair = $this->createMock(ForeignKeyRepair::class);
        $repair->method('getDefinitions')->willReturn([[null, '{{%freeform_submissions}}', 'id', '{{%elements}}', 'id', 'CASCADE', null]]);
        $repair->method('inspect')->willReturn(['status' => 'missing', 'orphanCount' => 0, 'message' => 'Missing key']);
        $repair->expects($this->never())->method('restore');
        $integrity = $this->createMock(DatabaseIntegrity::class);
        $integrity->method('inspect')->willReturn([['relationship' => 'test', 'message' => 'Missing index']]);
        $scan = $this->createMock(IntegrityScan::class);
        $scan->method('getTasks')->willReturn([['type' => 'duplicates', 'table' => 'test', 'columns' => ['id'], 'error' => null]]);
        $scan->method('scanTask')->willReturn(['cursor' => 0, 'maxId' => null, 'affected' => 2, 'complete' => true, 'error' => null]);
        $controller->method('createRepair')->willReturn($repair);
        $controller->method('createIntegrity')->willReturn($integrity);
        $controller->method('createScan')->willReturn($scan);

        $this->assertSame(Command::FAILURE, $this->runCommand($controller, ['--apply' => true]));
    }

    public function testOrphanCleanupIsReadOnlyByDefault(): void
    {
        [$controller, $cleanup] = $this->cleanupFixture();
        $cleanup->expects($this->once())->method('run')->with(false)->willReturn([['table' => 'test', 'deleted' => 3, 'cleared' => 1]]);

        $this->assertSame(Command::FAILURE, $this->runCommand($controller));
    }

    public function testOrphanCleanupDryRunOverridesApply(): void
    {
        [$controller, $cleanup] = $this->cleanupFixture();
        $cleanup->expects($this->once())->method('run')->with(false)->willReturn([]);

        $this->assertSame(Command::SUCCESS, $this->runCommand($controller, ['--apply' => true, '--dry-run' => true]));
    }

    public function testOrphanCleanupApplyReportsDeletedRows(): void
    {
        [$controller, $cleanup] = $this->cleanupFixture();
        $cleanup->expects($this->once())->method('run')->with(true)->willReturn([['table' => 'test', 'deleted' => 3, 'cleared' => 1]]);

        $this->assertSame(Command::SUCCESS, $this->runCommand($controller, ['--apply' => true]));
    }

    public function testOrphanCleanupFailuresReturnNonzeroExitCode(): void
    {
        [$controller, $cleanup] = $this->cleanupFixture();
        $cleanup->method('run')->willThrowException(new \RuntimeException('Cleanup failed'));

        $this->assertSame(Command::FAILURE, $this->runCommand($controller, ['--apply' => true]));
    }

    private function cleanupFixture(): array
    {
        $controller = $this->getMockBuilder(DatabaseDeleteOrphansCommand::class)->onlyMethods(['createCleanup'])->getMock();
        $cleanup = $this->createMock(OrphanCleanup::class);
        $controller->method('createCleanup')->willReturn($cleanup);

        return [$controller, $cleanup];
    }

    private function fixture(string $status = 'missing', int $orphans = 0): array
    {
        $controller = $this->getMockBuilder(DatabaseRepairForeignKeysCommand::class)
            ->onlyMethods(['createRepair'])
            ->getMock()
        ;
        $repair = $this->createMock(ForeignKeyRepair::class);
        $definition = [null, '{{%freeform_submissions}}', 'id', '{{%elements}}', 'id', 'CASCADE', null];
        $repair->method('getDefinitions')->willReturn([$definition]);
        $repair->method('inspect')->willReturn(['status' => $status, 'orphanCount' => $orphans, 'message' => 'Test result.']);
        $controller->method('createRepair')->willReturn($repair);

        return [$controller, $repair, $definition];
    }

    private function runCommand(Command $command, array $options = []): int
    {
        $command->setLaravel(app());

        return $command->run(new ArrayInput($options), new NullOutput());
    }
}
