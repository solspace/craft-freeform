<?php

namespace Solspace\Freeform\Tests\Bundles\Backup;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Backup\Export\ExportStreamRunner;
use Solspace\Freeform\Bundles\Backup\Export\ExpressFormsExporter;
use Solspace\Freeform\Bundles\Backup\Export\FileExportReader;
use Solspace\Freeform\Bundles\Backup\Export\FormieV3Exporter;
use Solspace\Freeform\Bundles\Backup\Export\FreeformFormsExporter;
use Solspace\Freeform\Bundles\Backup\Import\ImportStreamRunner;

#[CoversClass(ExportStreamRunner::class)]
#[CoversClass(ImportStreamRunner::class)]
class StreamRunnersTest extends TestCase
{
    public function testExportAndImportTokensUseDistinctCacheKeys(): void
    {
        $this->assertSame('freeform-export--abc', ExportStreamRunner::exportKey('abc'));
        $this->assertSame('freeform-export-file--abc', ExportStreamRunner::exportFileKey('abc'));
        $this->assertSame('freeform-import--abc', ImportStreamRunner::importKey('abc'));
    }

    public function testNormalizeConfigAcceptsTheClientExporterNamesWithLeadingBackslash(): void
    {
        foreach ([ExpressFormsExporter::class, FileExportReader::class, FormieV3Exporter::class] as $class) {
            $config = ImportStreamRunner::normalizeConfig([
                'exporter' => '\\'.$class,
                'options' => ['a' => 1],
            ]);

            $this->assertSame(['exporter' => $class, 'options' => ['a' => 1]], $config);
        }
    }

    public function testNormalizeConfigDefaultsOptionsToAnEmptyArray(): void
    {
        $this->assertSame(
            ['exporter' => ExpressFormsExporter::class, 'options' => []],
            ImportStreamRunner::normalizeConfig(['exporter' => ExpressFormsExporter::class]),
        );
        $this->assertSame(
            ['exporter' => ExpressFormsExporter::class, 'options' => []],
            ImportStreamRunner::normalizeConfig(['exporter' => ExpressFormsExporter::class, 'options' => 'x']),
        );
    }

    public function testNormalizeConfigRejectsMissingExpiredAndNonExporterPayloads(): void
    {
        $this->assertNull(ImportStreamRunner::normalizeConfig(null));
        $this->assertNull(ImportStreamRunner::normalizeConfig(false));
        $this->assertNull(ImportStreamRunner::normalizeConfig([]));
        $this->assertNull(ImportStreamRunner::normalizeConfig(['exporter' => '']));
        $this->assertNull(ImportStreamRunner::normalizeConfig(['exporter' => ['x']]));
        $this->assertNull(ImportStreamRunner::normalizeConfig(['exporter' => 'Nope\Missing\Class']));
        // Arbitrary container-resolvable classes must never be instantiated from a client payload.
        $this->assertNull(ImportStreamRunner::normalizeConfig(['exporter' => \stdClass::class]));
        $this->assertNull(ImportStreamRunner::normalizeConfig(['exporter' => FreeformFormsExporter::class]));
    }

    public function testTemplateEntryNameDistinguishesSingleFileAndFolderTemplates(): void
    {
        $this->assertSame(
            'templates/formatting/flexbox.twig',
            ExportStreamRunner::templateEntryName('formatting', 'flexbox.twig', '/x/flexbox.twig'),
        );
        $this->assertSame(
            'templates/success/thanks.html',
            ExportStreamRunner::templateEntryName('success', 'thanks.html', '/x/thanks.html'),
        );
        $this->assertNull(ExportStreamRunner::templateEntryName('formatting', 'bootstrap/index.twig', '/x/bootstrap/index.twig'));
        $this->assertNull(ExportStreamRunner::templateEntryName('success', 'thanks/index.html', '/x/thanks/index.html'));
    }
}
