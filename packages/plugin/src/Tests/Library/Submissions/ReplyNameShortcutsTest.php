<?php

namespace Solspace\Freeform\Tests\Library\Submissions;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Library\Submissions\ReplyNameShortcuts;

#[CoversClass(ReplyNameShortcuts::class)]
class ReplyNameShortcutsTest extends TestCase
{
    #[DataProvider('translatedNames')]
    public function testBuildsShortcutsFromLocalizedLabels(string $givenLabel, string $familyLabel): void
    {
        $result = ReplyNameShortcuts::prependTo([
            ['handle' => 'fieldA', 'label' => $givenLabel, 'value' => 'Élodie Marie'],
            ['handle' => 'fieldB', 'label' => $familyLabel, 'value' => 'de la Cruz'],
        ]);

        self::assertSame(['name', 'firstName', 'lastName'], array_column(\array_slice($result, 0, 3), 'handle'));
        self::assertSame(['Élodie Marie de la Cruz', 'Élodie Marie', 'de la Cruz'], array_column(\array_slice($result, 0, 3), 'value'));
        self::assertSame([true, true, true], array_column($result, 'shortcut'));
    }

    public static function translatedNames(): iterable
    {
        yield 'English' => ['First name', 'Last name'];

        yield 'French' => ['Prénom', 'Nom'];

        yield 'German' => ['Vorname', 'Nachname'];

        yield 'Dutch' => ['Voornaam', 'Achternaam'];

        yield 'Italian' => ['Nome', 'Cognome'];

        yield 'Spanish' => ['Nombre', 'Apellidos'];

        yield 'Portuguese' => ['Nome', 'Apelido'];
    }

    public function testFullNameHandleAndYourNameLabelCanSupplyAFirstName(): void
    {
        foreach ([
            ['handle' => 'fullName', 'label' => 'Contact', 'value' => 'Billy Bob'],
            ['handle' => 'fieldA', 'label' => 'Your name', 'value' => 'Billy Bob'],
        ] as $field) {
            $result = array_column(ReplyNameShortcuts::prependTo([$field]), 'value', 'handle');
            self::assertSame('Billy Bob', $result['name']);
            self::assertSame('Billy', $result['firstName']);
            self::assertArrayNotHasKey('lastName', $result);
        }
    }

    public function testAnExplicitFirstNameOverridesTheFullNameGuess(): void
    {
        $result = array_column(ReplyNameShortcuts::prependTo([
            ['handle' => 'fullName', 'label' => 'Full Name', 'value' => 'Billy Bob'],
            ['handle' => 'firstName', 'label' => 'First Name', 'value' => 'Billy Ray'],
        ]), 'value', 'handle');

        self::assertSame('Billy Bob', $result['name']);
        self::assertSame('Billy Ray', $result['firstName']);
    }

    public function testOnlyTheGeneratedNameGetsAShortcutBadgeWhenBothFieldsExist(): void
    {
        $firstName = ['handle' => 'firstName', 'label' => 'Given Name', 'value' => 'Billy'];
        $lastName = ['handle' => 'lastName', 'label' => 'Last Name', 'value' => 'Bob'];

        self::assertSame([
            ['handle' => 'name', 'label' => 'Name', 'value' => 'Billy Bob', 'shortcut' => true],
            $firstName,
            $lastName,
        ], ReplyNameShortcuts::prependTo([$firstName, $lastName]));
    }

    public function testAmbiguousOrSurnameFirstNamesKeepTheirOriginalValues(): void
    {
        $fields = [
            ['handle' => 'fieldA', 'label' => 'Name', 'value' => 'Avery Rivera'],
            ['handle' => 'fieldB', 'label' => 'Name', 'value' => 'Billy Bob'],
        ];
        self::assertSame($fields, ReplyNameShortcuts::prependTo($fields));

        foreach (['Bob, Billy', 'Dr. Billy Bob', '山田 太郎', 'Cher'] as $name) {
            $result = array_column(ReplyNameShortcuts::prependTo([
                ['handle' => 'fullName', 'label' => 'Name', 'value' => $name],
            ]), 'value', 'handle');
            self::assertSame($name, $result['name']);
            self::assertArrayNotHasKey('firstName', $result);
        }
    }

    public function testSpanishFullValueIsNotRepeatedWhenSurnameIsAlsoPresent(): void
    {
        $result = array_column(ReplyNameShortcuts::prependTo([
            ['handle' => 'name', 'label' => 'Nombre', 'value' => 'María José García'],
            ['handle' => 'lastName', 'label' => 'Apellidos', 'value' => 'García'],
        ]), 'value', 'handle');

        self::assertSame('María José García', $result['name']);
        self::assertSame('María José', $result['firstName']);
    }

    public function testAnAmbiguousFirstNameDoesNotReplaceEitherExplicitField(): void
    {
        $result = array_column(ReplyNameShortcuts::prependTo([
            ['handle' => 'fullname', 'label' => 'Full Name', 'value' => 'Billy Bob'],
            ['handle' => 'firstA', 'label' => 'First Name', 'value' => 'Billy'],
            ['handle' => 'firstB', 'label' => 'First Name', 'value' => 'Avery'],
        ]), 'value', 'handle');

        self::assertArrayNotHasKey('firstName', $result);
        self::assertSame('Billy', $result['firstA']);
        self::assertSame('Avery', $result['firstB']);
    }
}
