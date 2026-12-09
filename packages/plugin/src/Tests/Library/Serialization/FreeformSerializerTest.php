<?php

namespace Solspace\Freeform\Tests\Library\Serialization;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Collections\Collection;
use Solspace\Freeform\Library\Persistence\SoftRecord;
use Solspace\Freeform\Library\Serialization\FreeformSerializer;
use Solspace\Freeform\Library\Serialization\Normalizers\CustomNormalizerInterface;
use Solspace\Freeform\Library\Serialization\Normalizers\IdentificationNormalizer;
use Solspace\Freeform\Library\Serialization\Normalizers\IdentificatorInterface;
use Solspace\Freeform\Models\Settings;

#[CoversClass(FreeformSerializer::class)]
class FreeformSerializerTest extends TestCase
{
    public function testCollectionToArray(): void
    {
        $serializer = new FreeformSerializer();
        $collection = new TestCollection();
        $collection->add('1')->add(2)->add('three');

        $output = $serializer->serialize($collection, 'json');

        $this->assertSame(
            '["1",2,"three"]',
            $output
        );
    }

    public function testEmptyCollectionToArray(): void
    {
        $serializer = new FreeformSerializer();
        $collection = new TestCollection();

        $output = $serializer->serialize($collection, 'json', ['preserve_empty_objects' => false]);

        $this->assertSame(
            '[]',
            $output
        );
    }

    public function testToArrayCustomNormalizer(): void
    {
        $serializer = new FreeformSerializer();
        $output = $serializer->serialize(new TestCustomArray(), 'json');

        $this->assertSame(
            '["Test string",true,123]',
            $output
        );
    }

    public function testToStringCustomNormalizer(): void
    {
        $serializer = new FreeformSerializer();
        $output = $serializer->serialize(new TestCustomString(), 'json');

        $this->assertSame(
            '"Test string"',
            $output
        );
    }

    public function testToIdentificatorOnContext(): void
    {
        $serializer = new FreeformSerializer();
        $output = $serializer->serialize(new TestToIdentifier(), 'json', [
            IdentificationNormalizer::NORMALIZE_TO_IDENTIFICATORS => true,
        ]);

        $this->assertSame(
            '123',
            $output
        );
    }

    public function testToDefaultWithNoIdentificatorContext(): void
    {
        $serializer = new FreeformSerializer();
        $output = $serializer->serialize(new TestToIdentifier(), 'json');

        $this->assertSame(
            '{"name":"Test","id":123,"data":[1,2,3]}',
            $output
        );
    }

    public function testSoftRecordSerializesAttributesWithoutDatabaseConnection(): void
    {
        $serializer = new FreeformSerializer();
        $record = new TestSoftRecord();
        $record->id = 42;
        $record->name = 'Wrapper One';
        $record->handle = 'wrapperOne';

        $decoded = json_decode($serializer->serialize($record, 'json'), true);

        $this->assertSame([
            'id' => 42,
            'name' => 'Wrapper One',
            'handle' => 'wrapperOne',
        ], $decoded);
    }

    public function testSettingsSerializesWithoutCircularMessageBag(): void
    {
        $serializer = new FreeformSerializer();
        $settings = new Settings();
        $settings->addError('pluginName', 'Example validation message');

        $decoded = json_decode($serializer->serialize($settings, 'json'), true, 512, \JSON_THROW_ON_ERROR);

        $this->assertIsArray($decoded);
        $this->assertArrayHasKey('pluginName', $decoded);
        $this->assertArrayHasKey('defaults', $decoded);
        $this->assertIsArray($decoded['defaults']);
        $this->assertArrayNotHasKey('errors', $decoded);
    }
}

class TestCustomArray implements CustomNormalizerInterface
{
    public string $test = 'Test string';
    public bool $bool = true;
    public int $int = 123;

    public function normalize(): array
    {
        return [$this->test, $this->bool, $this->int];
    }
}

class TestCustomString implements CustomNormalizerInterface
{
    public string $test = 'Test string';
    public bool $bool = true;
    public int $int = 123;

    public function normalize(): string
    {
        return $this->test;
    }
}

class TestToIdentifier implements IdentificatorInterface
{
    public string $name = 'Test';
    public int $id = 123;
    public array $data = [1, 2, 3];

    public function getNormalizeIdentificator(): int|string|null
    {
        return $this->id;
    }
}

class TestCollection extends Collection {}

class TestSoftRecord extends SoftRecord {}
