<?php

namespace Solspace\Freeform\Tests\Translations;

use PhpParser\Node\ArrayItem;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Activity\ActivityContext;

#[CoversNothing]
class TranslationCatalogTest extends TestCase
{
    #[TestWith(['en'])]
    #[TestWith(['de'])]
    #[TestWith(['fr'])]
    #[TestWith(['it'])]
    #[TestWith(['nl'])]
    public function testUnmergedCatalogsDefineEachKeyOnlyOnce(string $language): void
    {
        $parser = (new ParserFactory())->createForHostVersion();
        $finder = new NodeFinder();
        $definitions = [];

        // Merging or requiring the catalogs would hide overwritten array keys.
        foreach (glob(__DIR__.'/../../translations/'.$language.'/*.php') as $file) {
            $nodes = $parser->parse(file_get_contents($file));
            foreach ($finder->findInstanceOf($nodes, ArrayItem::class) as $item) {
                self::assertInstanceOf(String_::class, $item->key);
                $key = $item->key->value;
                $location = basename($file).':'.$item->getStartLine();
                self::assertArrayNotHasKey($key, $definitions, \sprintf(
                    '%s duplicate translation at %s (first defined at %s).',
                    $language,
                    $location,
                    $definitions[$key] ?? $location,
                ));
                $definitions[$key] = $location;
            }
        }
    }

    #[TestWith(['en'])]
    #[TestWith(['de'])]
    #[TestWith(['fr'])]
    #[TestWith(['it'])]
    #[TestWith(['nl'])]
    public function testEveryRegisteredMessageHasATranslationWithTheSamePlaceholders(string $language): void
    {
        $english = require __DIR__.'/../../translations/en/freeform.php';
        $catalog = require __DIR__.'/../../translations/'.$language.'/freeform.php';

        foreach ($english as $message => $value) {
            self::assertIsString($message, 'Translation keys must be messages, not evaluated PHP expressions.');
            self::assertIsString($value, $message);
            self::assertArrayHasKey($message, $catalog, $language.': '.$message);
            self::assertIsString($catalog[$message], $language.': '.$message);
            self::assertNotSame('', trim($catalog[$message]), $language.': '.$message);
            preg_match_all('/\{[A-Za-z_]\w*\}/', $message, $expected);
            preg_match_all('/\{[A-Za-z_]\w*\}/', $catalog[$message], $actual);
            sort($expected[0]);
            sort($actual[0]);
            self::assertSame($expected[0], $actual[0], $language.': '.$message);
        }

        foreach ($catalog as $message => $translation) {
            self::assertIsString($message);
            self::assertIsString($translation, $language.': '.$message);
            self::assertNotSame('', trim($translation), $language.': '.$message);
        }
    }

    #[TestWith(['en'])]
    #[TestWith(['de'])]
    #[TestWith(['fr'])]
    #[TestWith(['it'])]
    #[TestWith(['nl'])]
    public function testConnectionCheckFailureMessagesHaveTranslations(string $language): void
    {
        $catalog = require __DIR__.'/../../translations/'.$language.'/freeform.php';
        foreach (ActivityContext::REASONS[ActivityContext::INTEGRATION_CHECK_FAILED] as $message) {
            self::assertArrayHasKey($message, $catalog, $language.': '.$message);
            if ('en' !== $language) {
                self::assertNotSame($message, $catalog[$message], $language.': '.$message);
            }
        }
    }

    #[TestWith(['en'])]
    #[TestWith(['de'])]
    #[TestWith(['fr'])]
    #[TestWith(['it'])]
    #[TestWith(['nl'])]
    public function testNotificationRecipientPluralsFormatSingularAndPluralCounts(string $language): void
    {
        $catalog = require __DIR__.'/../../translations/'.$language.'/freeform.php';
        foreach ([
            '{count, plural, one{1 email} other{# emails}}',
            '{count, plural, one{1 submission selected} other{# submissions selected}}',
        ] as $message) {
            foreach ([1, 2] as $count) {
                $formatted = \MessageFormatter::formatMessage($language, $catalog[$message], ['count' => $count]);
                self::assertIsString($formatted, $language.': '.$message);
                self::assertStringContainsString((string) $count, $formatted);
                self::assertStringNotContainsString('{', $formatted);
            }
        }
    }

    #[TestWith(['en'])]
    #[TestWith(['de'])]
    #[TestWith(['fr'])]
    #[TestWith(['it'])]
    #[TestWith(['nl'])]
    public function testMcpReviewCountsFormatInEachBundledLanguage(string $language): void
    {
        $catalog = require __DIR__.'/../../translations/'.$language.'/freeform.php';
        foreach ([
            '{count, plural, =0{No stored submission rows are affected.} one{# stored submission row may be affected.} other{# stored submission rows may be affected.}}',
            '{count, plural, =0{No submission rows currently have stored content for this field.} one{# submission row currently has stored content for this field.} other{# submission rows currently have stored content for this field.}}',
            '{count, plural, one{# conditional rule reference} other{# conditional rule references}}',
        ] as $message) {
            foreach ([0, 1, 2] as $count) {
                $formatted = \MessageFormatter::formatMessage($language, $catalog[$message], ['count' => $count]);
                self::assertIsString($formatted, $language.': '.$message);
                self::assertStringNotContainsString('{', $formatted);
                if (0 !== $count) {
                    self::assertStringContainsString((string) $count, $formatted);
                }
            }
        }
    }
}
