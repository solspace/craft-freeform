<?php

namespace Solspace\Freeform\Tests\Http\Controllers\Api;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Http\Controllers\Api\Fields\FieldFavoritesController;
use Solspace\Freeform\Http\Controllers\Api\Fields\FieldTypeGroupsController;
use Solspace\Freeform\Http\Controllers\Api\Forms\FormAiGenerationController;
use Solspace\Freeform\Http\Controllers\Api\Forms\FormElementsController;
use Solspace\Freeform\Http\Controllers\Api\Forms\FormModalController;
use Solspace\Freeform\Http\Controllers\Api\Forms\FormWizardController;
use Solspace\Freeform\Http\Controllers\Api\ModalFormOptionsController;
use Symfony\Component\HttpFoundation\File\UploadedFile;

#[CoversClass(FieldFavoritesController::class)]
#[CoversClass(FieldTypeGroupsController::class)]
#[CoversClass(FormElementsController::class)]
#[CoversClass(FormModalController::class)]
#[CoversClass(ModalFormOptionsController::class)]
#[CoversClass(FormWizardController::class)]
#[CoversClass(FormAiGenerationController::class)]
class Slice7ControllersTest extends TestCase
{
    // --- Favorites ---------------------------------------------------------------------------

    public function testValidateNewFavoriteAcceptsCompletePayload(): void
    {
        $this->assertSame([], FieldFavoritesController::validateNewFavorite('Text', ['a' => 1], 'My label'));
    }

    public function testValidateNewFavoriteReportsEveryMissingPart(): void
    {
        $this->assertSame(
            ['Could not determine field type', 'No properties defined', 'Label cannot be empty'],
            FieldFavoritesController::validateNewFavorite(null, [], ''),
        );
        $this->assertSame(
            ['Could not determine field type', 'No properties defined', 'Label cannot be empty'],
            FieldFavoritesController::validateNewFavorite(['x'], 'nope', 5),
        );
    }

    public function testHandleFromLabelStripsDisallowedCharacters(): void
    {
        $camel = static fn (string $value): string => lcfirst(str_replace(' ', '', ucwords($value)));

        $this->assertSame('myFavoriteField', FieldFavoritesController::handleFromLabel('my favorite field', $camel));
        $this->assertSame('a-b_c1', FieldFavoritesController::handleFromLabel('a-b_c1!?', $camel));
        $this->assertSame('', FieldFavoritesController::handleFromLabel('!!!', $camel));
    }

    public function testPreparePropertiesForcesLabelAndHandle(): void
    {
        $this->assertSame(
            ['required' => true, 'label' => 'Phone Number', 'handle' => 'phonenumber'],
            FieldFavoritesController::prepareProperties(
                ['required' => true, 'label' => 'ignored', 'handle' => 'ignored'],
                'Phone Number',
                static fn (string $value): string => strtolower($value),
            ),
        );
    }

    public function testParseUpdatePayloadKeepsOnlyNumericIdsWithArrayValues(): void
    {
        $this->assertSame(
            [3 => ['label' => 'A'], 7 => []],
            FieldFavoritesController::parseUpdatePayload([
                '3' => ['label' => 'A'],
                7 => [],
                'x' => ['label' => 'skip'],
                '9' => 'skip',
            ]),
        );
    }

    // --- Field type groups -------------------------------------------------------------------

    public function testDecodeTypes(): void
    {
        $this->assertSame(['A', 'B'], FieldTypeGroupsController::decodeTypes('["A","B"]'));
        $this->assertSame(['A'], FieldTypeGroupsController::decodeTypes('{"x":"A","y":3}'));
        $this->assertSame(['A'], FieldTypeGroupsController::decodeTypes(['A', 4]));
        $this->assertSame([], FieldTypeGroupsController::decodeTypes('nope'));
        $this->assertSame([], FieldTypeGroupsController::decodeTypes(null));
    }

    public function testParseGroupsNormalisesBody(): void
    {
        $this->assertSame(
            [
                'hidden' => ['H1'],
                'groups' => [
                    ['uid' => 'u1', 'label' => 'One', 'color' => '#fff', 'types' => ['A', 'B']],
                    ['uid' => null, 'label' => null, 'color' => null, 'types' => []],
                ],
            ],
            FieldTypeGroupsController::parseGroups([
                'hidden' => ['H1', 5],
                'grouped' => [
                    ['uid' => 'u1', 'label' => 'One', 'color' => '#fff', 'types' => [1 => 'A', 4 => 'B']],
                    ['types' => 'bad'],
                    'skip',
                ],
            ]),
        );
        $this->assertSame(['hidden' => [], 'groups' => []], FieldTypeGroupsController::parseGroups(['hidden' => 'x', 'grouped' => 'y']));
        $this->assertSame(['hidden' => [], 'groups' => []], FieldTypeGroupsController::parseGroups([]));
    }

    public function testAssembleProSplitsHiddenAndUnassigned(): void
    {
        $result = FieldTypeGroupsController::assemble(
            [
                ['id' => 1, 'label' => '__freeform_hidden__', 'color' => null, 'types' => '["Hid"]'],
                ['id' => 2, 'uid' => 'g', 'label' => 'Group', 'color' => 'red', 'types' => '["A"]'],
            ],
            ['A', 'B', 'Hid', 'C'],
            true,
        );

        $this->assertSame(['B', 'C'], $result->types);
        $this->assertSame(['Hid'], $result->groups->hidden);
        $this->assertSame(
            [['id' => 2, 'uid' => 'g', 'label' => 'Group', 'color' => 'red', 'types' => ['A']]],
            $result->groups->grouped,
        );
    }

    public function testAssembleNonProDropsUnknownTypesAndEmptyGroups(): void
    {
        $result = FieldTypeGroupsController::assemble(
            [
                ['uid' => 'g1', 'label' => 'One', 'color' => 'red', 'types' => '["A","Gone"]'],
                ['uid' => 'g2', 'label' => 'Empty', 'color' => 'blue', 'types' => '["Gone"]'],
            ],
            ['A', 'B'],
            false,
        );

        $this->assertSame(['B'], $result->types);
        $this->assertSame([], $result->groups['hidden']);
        $this->assertEquals(
            [(object) ['uid' => 'g1', 'label' => 'One', 'color' => 'red', 'types' => ['A']]],
            $result->groups['grouped'],
        );
    }

    public function testAssembleWithoutGroupsListsEveryType(): void
    {
        $result = FieldTypeGroupsController::assemble([], ['A', 'B'], true);

        $this->assertSame(['A', 'B'], $result->types);
        $this->assertSame([], $result->groups->hidden);
        $this->assertSame([], $result->groups->grouped);
    }

    // --- Elements ----------------------------------------------------------------------------

    public function testParsePaginationDefaultsToUnpaginated(): void
    {
        $this->assertSame(
            ['paginated' => false, 'limit' => 5, 'offset' => 0],
            FormElementsController::parsePagination([]),
        );
    }

    #[DataProvider('paginationCases')]
    public function testParsePaginationClamps(array $query, array $expected): void
    {
        $this->assertSame($expected, FormElementsController::parsePagination($query));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, array{paginated: bool, limit: int, offset: int}}>
     */
    public static function paginationCases(): iterable
    {
        yield 'explicit' => [['limit' => '10', 'offset' => '20'], ['paginated' => true, 'limit' => 10, 'offset' => 20]];

        yield 'limit too high' => [['limit' => '999'], ['paginated' => true, 'limit' => 50, 'offset' => 0]];

        yield 'limit zero' => [['limit' => '0'], ['paginated' => true, 'limit' => 1, 'offset' => 0]];

        yield 'negative offset' => [['limit' => '5', 'offset' => '-4'], ['paginated' => true, 'limit' => 5, 'offset' => 0]];

        yield 'offset only stays unpaginated' => [['offset' => '3'], ['paginated' => false, 'limit' => 5, 'offset' => 3]];
    }

    public function testElementItemAndPayload(): void
    {
        $this->assertSame('Entry 4', FormElementsController::elementTitle(null, 4));
        $this->assertSame('Entry 4', FormElementsController::elementTitle('', 4));
        $this->assertSame('Home', FormElementsController::elementTitle('Home', 4));

        $item = FormElementsController::toItem(4, 'Home', 'Entry', 'live', '/admin/entries/4');
        $this->assertSame(['id' => 4, 'title' => 'Home', 'type' => 'Entry', 'status' => 'Live', 'url' => '/admin/entries/4'], $item);
        $this->assertSame('', FormElementsController::toItem(1, 'x', 'Entry', null, null)['status']);

        $this->assertSame([$item], FormElementsController::toPayload([$item], 9, false, 5, 0));
        $this->assertSame(
            ['items' => [$item], 'total' => 9, 'offset' => 5, 'limit' => 5],
            FormElementsController::toPayload([$item], 9, true, 5, 5),
        );
    }

    // --- Modal -------------------------------------------------------------------------------

    #[DataProvider('formTypeCases')]
    public function testIsFormTypeAllowed(mixed $type, bool $locked, bool $canChange, bool $expected): void
    {
        $this->assertSame(
            $expected,
            FormModalController::isFormTypeAllowed($type, ['Regular', 'Other'], 'Regular', $locked, $canChange),
        );
    }

    /**
     * @return iterable<string, array{mixed, bool, bool, bool}>
     */
    public static function formTypeCases(): iterable
    {
        yield 'default type' => ['Regular', true, false, true];

        yield 'other type allowed' => ['Other', false, true, true];

        yield 'other type locked' => ['Other', true, true, false];

        yield 'other type without permission' => ['Other', false, false, false];

        yield 'unknown type' => ['Nope', false, true, false];

        yield 'non-string type' => [['Regular'], false, true, false];

        yield 'null type' => [null, false, true, false];
    }

    public function testBuildPersistDataMirrorsYiiPayload(): void
    {
        $data = (object) ['name' => 'Contact', 'handle' => 'contact', 'storeData' => true, 'extra' => 'kept'];

        $persist = FormModalController::buildPersistData($data, 'uid-1', 'Regular', [1, 2]);

        $this->assertSame('uid-1', $persist->form->uid);
        $this->assertSame('Regular', $persist->form->type);
        $this->assertSame('kept', $persist->form->extra);
        $this->assertSame('', $persist->form->formattingTemplate);
        $this->assertEquals(
            (object) [
                'name' => 'Contact',
                'type' => 'Regular',
                'handle' => 'contact',
                'formattingTemplate' => '',
                'storeData' => true,
                'sites' => [1, 2],
            ],
            $persist->form->settings->general,
        );
        $this->assertObjectNotHasProperty('settings', $data, 'input payload must not be mutated');
    }

    public function testBuildPersistDataPrefersPostedSites(): void
    {
        $persist = FormModalController::buildPersistData(
            (object) ['name' => 'A', 'handle' => 'a', 'storeData' => false, 'sites' => [3], 'formattingTemplate' => 'flexbox.twig'],
            'u',
            'Regular',
            [1, 2],
        );

        $this->assertSame([3], $persist->form->settings->general->sites);
        $this->assertSame('flexbox.twig', $persist->form->settings->general->formattingTemplate);
        $this->assertFalse($persist->form->settings->general->storeData);
    }

    public function testModalOptionsPayload(): void
    {
        $template = static fn (string $file, string $name): object => new class($file, $name) {
            public function __construct(private string $file, private string $name) {}

            public function getFileName(): string
            {
                return $this->file;
            }

            public function getName(): string
            {
                return $this->name;
            }
        };

        $payload = ModalFormOptionsController::toPayload(
            [['class' => 'Regular', 'name' => 'Regular', 'properties' => ['a' => 1], 'ignored' => true]],
            [3 => (object) ['id' => 1, 'name' => 'Pending', 'isDefault' => true, 'color' => 'x']],
            [$template('flexbox.twig', 'Flexbox')],
            [$template('mine.twig', 'Mine')],
            [$template('thanks.twig', 'Thanks')],
            false,
            'flexbox.twig',
            true,
        );

        $this->assertSame([['className' => 'Regular', 'name' => 'Regular', 'properties' => ['a' => 1]]], $payload['types']);
        $this->assertSame([['name' => 'Pending', 'id' => 1, 'isDefault' => true]], $payload['statuses']);
        $this->assertSame(
            [
                'native' => [],
                'custom' => [['id' => 'mine.twig', 'name' => 'Mine']],
                'success' => [['id' => 'thanks.twig', 'name' => 'Thanks']],
                'default' => 'flexbox.twig',
            ],
            $payload['templates'],
        );
        $this->assertTrue($payload['ajax']);

        $withSamples = ModalFormOptionsController::toPayload([], [], [$template('flexbox.twig', 'Flexbox')], [], [], true, '', false);
        $this->assertSame([['id' => 'flexbox.twig', 'name' => 'Flexbox']], $withSamples['templates']['native']);
        $this->assertFalse($withSamples['ajax']);
    }

    // --- Wizard ------------------------------------------------------------------------------

    public function testWizardRequestToken(): void
    {
        $this->assertTrue(FormWizardController::isValidRequestToken('123e4567-e89b-12d3-a456-426614174000'));
        $this->assertFalse(FormWizardController::isValidRequestToken('123E4567-E89B-12D3-A456-426614174000'));
        $this->assertFalse(FormWizardController::isValidRequestToken('short'));
        $this->assertFalse(FormWizardController::isValidRequestToken(null));
        $this->assertFalse(FormWizardController::isValidRequestToken(['x']));
    }

    public function testWizardIdempotencyKeyMatchesYii(): void
    {
        $this->assertSame('freeform-wizard:5:tok', FormWizardController::idempotencyKey(5, 'tok'));
    }

    // --- AI generation -----------------------------------------------------------------------

    public function testRequestIdValidation(): void
    {
        $this->assertTrue(FormAiGenerationController::isValidRequestId(str_repeat('a1', 16)));
        $this->assertFalse(FormAiGenerationController::isValidRequestId(str_repeat('a1', 16)."\n"));
        $this->assertFalse(FormAiGenerationController::isValidRequestId(str_repeat('A1', 16)));
        $this->assertFalse(FormAiGenerationController::isValidRequestId('abc'));
        $this->assertFalse(FormAiGenerationController::isValidRequestId(123));
    }

    public function testIsMultipart(): void
    {
        $this->assertTrue(FormAiGenerationController::isMultipart('multipart/form-data; boundary=x'));
        $this->assertTrue(FormAiGenerationController::isMultipart('Multipart/Form-Data'));
        $this->assertFalse(FormAiGenerationController::isMultipart('application/json'));
        $this->assertFalse(FormAiGenerationController::isMultipart(null));
    }

    public function testParseInputTrimsStrings(): void
    {
        $this->assertSame(
            ['prompt' => 'Make a form', 'name' => 'Contact', 'integrationUid' => 'uid', 'requestId' => 'abc', 'referenceFileCount' => '2'],
            FormAiGenerationController::parseInput([
                'prompt' => '  Make a form ',
                'name' => ' Contact',
                'integrationUid' => "uid\n",
                'requestId' => 'abc',
                'referenceFileCount' => '2',
            ]),
        );

        $this->assertSame(
            ['prompt' => '', 'name' => null, 'integrationUid' => '', 'requestId' => null, 'referenceFileCount' => null],
            FormAiGenerationController::parseInput(['prompt' => ['x'], 'name' => 5]),
        );
    }

    public function testNormalizeUploads(): void
    {
        $this->requireSymfonyHttpFoundation();

        $file = new UploadedFile(__FILE__, 'a.pdf', 'application/pdf', null, true);

        $this->assertSame([], FormAiGenerationController::normalizeUploads(null));
        $this->assertSame([], FormAiGenerationController::normalizeUploads('string'));
        $this->assertSame([$file], FormAiGenerationController::normalizeUploads($file));
        $this->assertSame([$file], FormAiGenerationController::normalizeUploads([null, $file, 'x']));
    }

    public function testToYiiUploadConfigForValidUpload(): void
    {
        $this->requireSymfonyHttpFoundation();

        $file = new UploadedFile(__FILE__, 'brief.pdf', 'application/pdf', null, true);

        $this->assertSame(
            ['name' => 'brief.pdf', 'tempName' => __FILE__, 'type' => 'application/pdf', 'size' => filesize(__FILE__), 'error' => \UPLOAD_ERR_OK],
            FormAiGenerationController::toYiiUploadConfig($file),
        );
    }

    public function testToYiiUploadConfigForFailedUploadHasNoTempFile(): void
    {
        $this->requireSymfonyHttpFoundation();

        $file = new UploadedFile(__FILE__, 'big.pdf', 'application/pdf', \UPLOAD_ERR_INI_SIZE, true);

        $config = FormAiGenerationController::toYiiUploadConfig($file);

        $this->assertSame('', $config['tempName']);
        $this->assertSame(0, $config['size']);
        $this->assertSame(\UPLOAD_ERR_INI_SIZE, $config['error']);
    }

    public function testToYiiUploadConfigForMissingTempFileIsAnError(): void
    {
        $this->requireSymfonyHttpFoundation();

        $file = new UploadedFile(__FILE__, 'gone.pdf', 'application/pdf', \UPLOAD_ERR_OK, true);
        $config = FormAiGenerationController::toYiiUploadConfig($file);
        $this->assertSame(\UPLOAD_ERR_OK, $config['error']);

        $missing = new class(__FILE__, 'gone.pdf', 'application/pdf', \UPLOAD_ERR_OK, true) extends UploadedFile {
            public function getPathname(): string
            {
                return '/definitely/not/here.pdf';
            }
        };
        $config = FormAiGenerationController::toYiiUploadConfig($missing);

        $this->assertSame('', $config['tempName']);
        $this->assertSame(\UPLOAD_ERR_NO_FILE, $config['error']);
    }

    private function requireSymfonyHttpFoundation(): void
    {
        if (!class_exists(UploadedFile::class)) {
            $this->markTestSkipped('symfony/http-foundation is not installed (Craft 6 provides it).');
        }
    }
}
