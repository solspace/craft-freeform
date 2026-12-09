<?php

namespace Solspace\Freeform\Tests\Commands;

use Illuminate\Console\Command;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Console\Commands\PurgeUnfinalizedAssetsCommand;
use Solspace\Freeform\Freeform;
use Solspace\Freeform\Services\FilesService;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(PurgeUnfinalizedAssetsCommand::class)]
class PurgeControllerTest extends TestCase
{
    use UsesCraft6Container;

    public function testUnfinalizedAssetsCannotPurgeAllInNoninteractiveMode(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::INVALID, $tester->execute(['--all' => true], ['interactive' => false]));
        self::assertStringContainsString('--all requires interactive confirmation.', $tester->getDisplay());
    }

    public function testDecliningConfirmationCancelsPurge(): void
    {
        $files = $this->createMock(FilesService::class);
        $files->expects(self::once())->method('countUnfinalizedAssets')->willReturn(3452);
        $files->expects(self::never())->method('cleanUpUnfinalizedAssets');
        $tester = $this->tester($files);
        $tester->setInputs(['no']);

        self::assertSame(Command::FAILURE, $tester->execute(['--all' => true], ['interactive' => true]));
        self::assertStringContainsString('permanently delete 3,452 unfinalized uploads across the site', $tester->getDisplay());
    }

    public function testEmptyPurgeSkipsConfirmationAndDeletion(): void
    {
        $files = $this->createMock(FilesService::class);
        $files->method('countUnfinalizedAssets')->willReturn(0);
        $files->expects(self::never())->method('cleanUpUnfinalizedAssets');
        $tester = $this->tester($files);

        self::assertSame(Command::SUCCESS, $tester->execute(['--all' => true], ['interactive' => true]));
        self::assertStringContainsString('No unfinalized Freeform uploads found.', $tester->getDisplay());
        self::assertStringNotContainsString('Continue?', $tester->getDisplay());
    }

    public function testAllAndAgeCannotBeCombined(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::INVALID, $tester->execute(['--all' => true, '--age-in-minutes' => '30']));
        self::assertStringContainsString('Use either --age-in-minutes or --all.', $tester->getDisplay());
    }

    public function testExplicitFalseStillRequiresAnAge(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::INVALID, $tester->execute(['--all' => false]));
        self::assertStringContainsString('Specify a positive age', $tester->getDisplay());
    }

    public function testConfirmedPurgeExplicitlyDisablesAgeLimit(): void
    {
        $files = $this->createMock(FilesService::class);
        $files->method('countUnfinalizedAssets')->willReturn(2);
        $files->expects(self::once())->method('cleanUpUnfinalizedAssets')->with(null, true)->willReturn(2);
        $tester = $this->tester($files);
        $tester->setInputs(['yes']);

        self::assertSame(Command::SUCCESS, $tester->execute(['--all' => true], ['interactive' => true]));
    }

    private function tester(?FilesService $files = null): CommandTester
    {
        $plugin = $this->createStub(Freeform::class);
        $plugin->method('__get')->willReturnMap([['files', $files]]);
        app()->instance(Freeform::class, $plugin);
        $command = new PurgeUnfinalizedAssetsCommand();
        $command->setLaravel(app());

        return new CommandTester($command);
    }
}
