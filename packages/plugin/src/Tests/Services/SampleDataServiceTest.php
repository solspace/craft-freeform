<?php

namespace Solspace\Freeform\Tests\Services;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Services\SampleDataService;

#[CoversClass(SampleDataService::class)]
class SampleDataServiceTest extends TestCase
{
    public function testCatalogContainsCommonGeneratorsAndOnlyBoundedStrings(): void
    {
        $catalog = (new SampleDataService())->getCatalog('en-US');
        $byId = array_column($catalog, null, 'id');
        foreach (['firstName', 'lastName', 'name', 'email', 'phoneNumber', 'company', 'streetAddress', 'city', 'postcode', 'sentence'] as $id) {
            self::assertArrayHasKey($id, $byId);
        }
        self::assertGreaterThan(60, \count($catalog));
        foreach ($catalog as $item) {
            self::assertIsString($item['value']);
            self::assertLessThanOrEqual(500, mb_strlen($item['value']));
            self::assertNotEmpty($item['label']);
        }
        foreach (['file', 'image', 'randomHtml', 'dateTime', 'randomElements', 'seed', 'addProvider'] as $id) {
            self::assertArrayNotHasKey($id, $byId);
        }
    }

    public function testOtherLocalesProduceUsableSamples(): void
    {
        foreach (['fr-FR', 'de-DE', 'nl-NL', 'it-IT'] as $locale) {
            $byId = array_column((new SampleDataService())->getCatalog($locale), null, 'id');
            self::assertNotEmpty($byId['firstName']['value']);
            self::assertNotEmpty($byId['company']['value']);
        }
    }

    public function testSentencesPresetReturnsThreeSentencesAsOneString(): void
    {
        $byId = array_column((new SampleDataService())->getCatalog('en-US'), null, 'id');

        self::assertArrayHasKey('sentences', $byId);
        self::assertSame('Sentences', $byId['sentences']['label']);
        self::assertSame(3, preg_match_all('/[.!?](?:\s|$)/u', $byId['sentences']['value']));
    }

    public function testPreviewResolvesPickerTokensAndKeepsSurroundingText(): void
    {
        $samples = new SampleDataService();

        self::assertMatchesRegularExpression('/^Hello .+!$/u', $samples->renderPickerDefault('Hello {{ faker.firstName|raw }}!', 'en-US'));
        self::assertSame(3, preg_match_all('/[.!?](?:\s|$)/u', $samples->renderPickerDefault('{{ faker.sentences(3, true) }}', 'en-US')));
        self::assertNull($samples->renderPickerDefault('Hello', 'en-US'));
        self::assertNull($samples->renderPickerDefault('{{ faker.numberBetween(1, 10) }}', 'en-US'));
        self::assertNull($samples->renderPickerDefault('{{ faker.firstName }} {{ form.name }}', 'en-US'));
        self::assertNull($samples->renderPickerDefault('{{ faker.firstName(3, true) }}', 'en-US'));
    }
}
