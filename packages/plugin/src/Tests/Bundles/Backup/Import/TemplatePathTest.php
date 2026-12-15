<?php

namespace Solspace\Freeform\Tests\Bundles\Backup\Import;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Backup\Import\TemplatePath;

#[CoversClass(TemplatePath::class)]
class TemplatePathTest extends TestCase
{
    public function testAllowsNestedTemplateEntry(): void
    {
        self::assertSame(
            realpath(__DIR__).\DIRECTORY_SEPARATOR.implode(\DIRECTORY_SEPARATOR, ['forms', 'example', 'index.twig']),
            TemplatePath::resolve(__DIR__, 'forms/example/index.twig'),
        );
    }

    #[DataProvider('invalidNames')]
    public function testRejectsInvalidTemplateName(string $name): void
    {
        $this->expectException(\RuntimeException::class);
        TemplatePath::resolve(__DIR__, $name);
    }

    public static function invalidNames(): iterable
    {
        yield 'absolute' => ['/index.twig'];

        yield 'parent directory' => ['forms/../index.twig'];

        yield 'ambiguous separator' => ['forms\index.twig'];

        yield 'non-template' => ['settings.yaml'];
    }

    public function testRejectsSymbolicLinksInsideTemplateDirectory(): void
    {
        $directory = tempnam(sys_get_temp_dir(), 'freeform-template-');
        unlink($directory);
        mkdir($directory);
        symlink(__DIR__, $directory.'/linked');

        try {
            $this->expectException(\RuntimeException::class);
            TemplatePath::resolve($directory, 'linked/index.twig');
        } finally {
            unlink($directory.'/linked');
            rmdir($directory);
        }
    }
}
