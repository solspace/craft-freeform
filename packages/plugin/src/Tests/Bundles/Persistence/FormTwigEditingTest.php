<?php

namespace Solspace\Freeform\Tests\Bundles\Persistence;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Bundles\Persistence\FormTwigEditing;
use Solspace\Freeform\Library\Templates\BasicTwig;

#[CoversClass(FormTwigEditing::class)]
class FormTwigEditingTest extends TestCase
{
    public function testMappingErrorsIdentifyOnlyTheRejectedRows(): void
    {
        $values = ['leadMapping' => (object) [
            'title' => (object) ['type' => 'custom', 'value' => '{{ max(1, 2) }}'],
            'creator' => (object) ['type' => 'custom', 'value' => '{{ firstName|upper }}'],
            'owner' => (object) ['type' => 'relation', 'value' => ''],
        ]];

        $errors = FormTwigEditing::prepareMappingValues([], $values, false);

        self::assertSame(['leadMapping.title'], array_keys($errors));
        self::assertStringContainsString('Function "max" is not allowed', $errors['leadMapping.title']);
        self::assertTrue(BasicTwig::isBasic($values['leadMapping']->creator->value));
        self::assertSame('', $values['leadMapping']->owner->value);
    }

    public function testChangingAnExistingAdvancedMappingToADirectMappingIdentifiesThatRow(): void
    {
        $stored = ['leadMapping' => [
            'title' => ['type' => 'custom', 'value' => '{{ max(1, 2) }}'],
        ]];
        $values = ['leadMapping' => [
            'title' => ['type' => 'relation', 'value' => ''],
        ]];

        self::assertSame(['leadMapping.title'], array_keys(FormTwigEditing::prepareMappingValues($stored, $values, false)));
        self::assertSame('relation', $values['leadMapping']['title']['type']);
    }

    public function testRestrictedMappingsRejectDisallowedTwigAndKeepErrorsOnTheirRows(): void
    {
        $values = ['leadMapping' => (object) [
            'title' => (object) ['type' => 'custom', 'value' => '{{ max(1, 2) }}'],
            'creator' => (object) ['type' => 'custom', 'value' => '{{ firstName|upper }}'],
            'owner' => (object) ['type' => 'preset', 'value' => '{{ max(1, 2) }}'],
        ]];

        $errors = FormTwigEditing::validateRestrictedMappingValues($values);

        self::assertSame(['leadMapping.title'], array_keys($errors));
        self::assertCount(1, $errors['leadMapping.title']);
        self::assertStringContainsString('Unavailable in restricted Twig.', $errors['leadMapping.title'][0]);
    }
}
